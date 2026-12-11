<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class StaticAnalysisAndLintAuditTest extends TestCase
{
    public function test_pint_and_larastan_are_installed_and_configured(): void
    {
        $composer = json_decode(file_get_contents(base_path('composer.json')) ?: '{}', true);

        $this->assertIsArray($composer);
        $this->assertArrayHasKey('larastan/larastan', $composer['require-dev'] ?? []);
        $this->assertArrayHasKey('laravel/pint', $composer['require-dev'] ?? []);

        $phpstanConfigPath = base_path('phpstan.neon');
        $this->assertFileExists($phpstanConfigPath);

        $phpstanConfig = file_get_contents($phpstanConfigPath) ?: '';
        $this->assertStringContainsString('vendor/larastan/larastan/extension.neon', $phpstanConfig);
        $this->assertFileExists(base_path('vendor/bin/pint'));
        $this->assertFileExists(base_path('vendor/bin/phpstan'));
    }

    public function test_laravel_pint_passes_with_zero_style_issues(): void
    {
        $process = new Process([PHP_BINARY, base_path('vendor/bin/pint'), '--test'], base_path());
        $process->setTimeout(120);
        $process->run();

        $this->assertSame(
            0,
            $process->getExitCode(),
            "Laravel Pint reported style issues:\n".$process->getOutput().$process->getErrorOutput()
        );
        $this->assertStringContainsString('PASS', $process->getOutput());
    }

    public function test_larastan_phpstan_analyse_passes_with_zero_errors(): void
    {
        $process = new Process(
            [PHP_BINARY, base_path('vendor/bin/phpstan'), 'analyse', '--no-progress', '--memory-limit=512M'],
            base_path()
        );
        $process->setTimeout(240);
        $process->run();

        $this->assertSame(
            0,
            $process->getExitCode(),
            "Larastan/PHPStan reported errors:\n".$process->getOutput().$process->getErrorOutput()
        );
        $this->assertStringContainsString('[OK] No errors', $process->getOutput());
    }
}
