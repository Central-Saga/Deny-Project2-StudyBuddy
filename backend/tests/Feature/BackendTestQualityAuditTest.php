<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackendTestQualityAuditTest extends TestCase
{
    public function test_all_backend_tests_have_zero_tautological_assertions_and_at_least_two_assertions_per_method(): void
    {
        $dirs = [base_path('tests/Unit'), base_path('tests/Feature')];
        $tautologies = [];
        $underTwo = [];
        $scannedMethods = 0;

        foreach ($dirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            foreach (glob($dir.'/*.php') ?: [] as $file) {
                $code = (string) File::get($file);
                $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);
                $tokens = token_get_all($code);
                $count = count($tokens);

                // Deteksi pemanggilan tautologis via token PHP
                for ($i = 0; $i < $count; $i++) {
                    if (! is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING) {
                        continue;
                    }

                    $lower = strtolower($tokens[$i][1]);
                    if ($lower !== 'asserttrue' && $lower !== 'assertfalse') {
                        continue;
                    }

                    $j = $i + 1;
                    while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                        $j++;
                    }
                    if ($j >= $count || $tokens[$j] !== '(') {
                        continue;
                    }

                    $k = $j + 1;
                    while ($k < $count && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
                        $k++;
                    }
                    if ($k < $count && is_array($tokens[$k]) && $tokens[$k][0] === T_STRING) {
                        $arg = strtolower($tokens[$k][1]);
                        $m = $k + 1;
                        while ($m < $count && is_array($tokens[$m]) && $tokens[$m][0] === T_WHITESPACE) {
                            $m++;
                        }
                        if ($m < $count && ($tokens[$m] === ')' || $tokens[$m] === ',')) {
                            if (($lower === 'asserttrue' && $arg === 'true') || ($lower === 'assertfalse' && $arg === 'false')) {
                                $tautologies[] = "{$relative}:{$tokens[$i][2]}";
                            }
                        }
                    }
                }

                // Hitung jumlah assertion nyata pada setiap method test
                for ($i = 0; $i < $count; $i++) {
                    if (! is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                        continue;
                    }

                    $hasTestMeta = false;
                    for ($b = max(0, $i - 12); $b < $i; $b++) {
                        if (is_array($tokens[$b]) && $tokens[$b][0] === T_DOC_COMMENT && str_contains($tokens[$b][1], '@test')) {
                            $hasTestMeta = true;
                        }
                        if (is_array($tokens[$b]) && $tokens[$b][0] === T_STRING && $tokens[$b][1] === 'Test') {
                            $hasTestMeta = true;
                        }
                    }

                    $n = $i + 1;
                    while ($n < $count && is_array($tokens[$n]) && $tokens[$n][0] === T_WHITESPACE) {
                        $n++;
                    }
                    if ($n >= $count || ! is_array($tokens[$n]) || $tokens[$n][0] !== T_STRING) {
                        continue;
                    }

                    $methodName = $tokens[$n][1];
                    if (! str_starts_with($methodName, 'test') && ! $hasTestMeta) {
                        continue;
                    }

                    $scannedMethods++;

                    $p = $n + 1;
                    while ($p < $count && $tokens[$p] !== '{') {
                        $p++;
                    }
                    if ($p >= $count) {
                        continue;
                    }

                    $depth = 0;
                    $assertions = 0;
                    for ($q = $p; $q < $count; $q++) {
                        $tok = $tokens[$q];
                        if ($tok === '{' || (is_array($tok) && in_array($tok[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                            $depth++;
                        } elseif ($tok === '}') {
                            $depth--;
                            if ($depth === 0) {
                                break;
                            }
                        } elseif (is_array($tok) && $tok[0] === T_STRING) {
                            $call = strtolower($tok[1]);
                            if (
                                str_starts_with($call, 'assert')
                                || str_starts_with($call, 'expectexception')
                                || $call === 'shouldreceive'
                                || $call === 'shouldhavereceived'
                            ) {
                                $prev = $q - 1;
                                while ($prev >= $p && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
                                    $prev--;
                                }
                                if ($prev >= $p && is_array($tokens[$prev]) && in_array($tokens[$prev][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NULLSAFE_OBJECT_OPERATOR], true)) {
                                    $assertions++;
                                }
                            }
                        }
                    }

                    if ($assertions < 2) {
                        $underTwo[] = "{$relative}::{$methodName} ({$assertions})";
                    }
                }
            }
        }

        $this->assertGreaterThanOrEqual(220, $scannedMethods);
        $this->assertSame([], $tautologies, 'Ditemukan assertion tautologis: '.implode(', ', $tautologies));
        $this->assertSame([], $underTwo, 'Ditemukan test method dengan < 2 assertion: '.implode(', ', $underTwo));
    }

    public function test_phpunit_and_ci_configure_and_enforce_backend_code_coverage_threshold(): void
    {
        $phpunitXml = (string) File::get(base_path('phpunit.xml'));
        $this->assertStringContainsString('<source>', $phpunitXml);
        $this->assertStringContainsString('<directory>app</directory>', $phpunitXml);

        $ciYml = (string) File::get(dirname(base_path()).DIRECTORY_SEPARATOR.'.github'.DIRECTORY_SEPARATOR.'workflows'.DIRECTORY_SEPARATOR.'ci.yml');
        $this->assertMatchesRegularExpression('/coverage:\s*(pcov|xdebug)/', $ciYml);
        $this->assertStringContainsString('--coverage', $ciYml);
        $this->assertMatchesRegularExpression('/--min=(6[0-9]|[7-9][0-9]|100)/', $ciYml);
    }
}
