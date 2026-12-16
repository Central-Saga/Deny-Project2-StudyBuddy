<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DependencyPinningAndLockfileAuditTest extends TestCase
{
    public function test_node_version_is_pinned_and_matches_engines_dockerfile_and_ci(): void
    {
        $repoRoot = dirname(base_path());
        $nvmrcPath = $repoRoot.DIRECTORY_SEPARATOR.'.nvmrc';
        $nodeVersionPath = $repoRoot.DIRECTORY_SEPARATOR.'.node-version';

        $this->assertFileExists($nvmrcPath);
        $this->assertFileExists($nodeVersionPath);

        $nvmrc = trim((string) File::get($nvmrcPath));
        $nodeVersion = trim((string) File::get($nodeVersionPath));

        $this->assertNotSame('', $nvmrc);
        $this->assertSame($nvmrc, $nodeVersion);

        preg_match('/(\d+)/', $nvmrc, $majorMatch);
        $pinnedMajor = $majorMatch[1] ?? '';
        $this->assertNotSame('', $pinnedMajor);

        $rootPkg = json_decode((string) File::get($repoRoot.DIRECTORY_SEPARATOR.'package.json'), true);
        $frontendPkg = json_decode((string) File::get($repoRoot.DIRECTORY_SEPARATOR.'frontend'.DIRECTORY_SEPARATOR.'package.json'), true);

        $this->assertIsArray($rootPkg);
        $this->assertIsArray($frontendPkg);
        $this->assertStringContainsString($pinnedMajor, (string) ($rootPkg['engines']['node'] ?? ''));
        $this->assertStringContainsString($pinnedMajor, (string) ($frontendPkg['engines']['node'] ?? ''));

        $frontendDockerfile = (string) File::get($repoRoot.DIRECTORY_SEPARATOR.'frontend'.DIRECTORY_SEPARATOR.'Dockerfile');
        $this->assertStringContainsString("FROM node:{$pinnedMajor}-alpine", $frontendDockerfile);

        $ciYml = (string) File::get($repoRoot.DIRECTORY_SEPARATOR.'.github'.DIRECTORY_SEPARATOR.'workflows'.DIRECTORY_SEPARATOR.'ci.yml');
        $this->assertMatchesRegularExpression('/node-version-file:\s*[\'"]?(\.nvmrc|\.node-version)[\'"]?/', $ciYml);
        $this->assertStringContainsString('npm ci', $ciYml);
    }

    public function test_composer_and_npm_lockfiles_exist_and_php_version_matches_ci_and_dockerfile(): void
    {
        $repoRoot = dirname(base_path());

        $composerJson = json_decode((string) File::get(base_path('composer.json')), true);
        $composerLockPath = base_path('composer.lock');
        $frontendLockPath = $repoRoot.DIRECTORY_SEPARATOR.'frontend'.DIRECTORY_SEPARATOR.'package-lock.json';

        $this->assertIsArray($composerJson);
        $this->assertFileExists($composerLockPath);
        $this->assertFileExists($frontendLockPath);

        $phpConstraint = (string) ($composerJson['require']['php'] ?? '');
        $this->assertStringContainsString('8.4', $phpConstraint);

        $backendDockerfile = (string) File::get(base_path('Dockerfile'));
        $this->assertStringContainsString('FROM php:8.4-cli', $backendDockerfile);

        $ciYml = (string) File::get($repoRoot.DIRECTORY_SEPARATOR.'.github'.DIRECTORY_SEPARATOR.'workflows'.DIRECTORY_SEPARATOR.'ci.yml');
        $this->assertMatchesRegularExpression('/php-version:\s*["\']?8\.4["\']?/', $ciYml);
        $this->assertStringContainsString('composer install', $ciYml);
        $this->assertDoesNotMatchRegularExpression('/\bcomposer\s+update\b/', $ciYml);
    }
}
