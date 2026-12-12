<?php

declare(strict_types=1);

namespace Forwext\Tests\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversNothing]
final class ReleasePackagingPolicyTest extends TestCase
{
    public function testBindingFullAndUpdateNamesAreProduced(): void
    {
        $workflow = $this->read('.github/workflows/build-install-package.yml');
        $policy = $this->read('docs/release/versioning-policy.md');

        self::assertStringContainsString('forwext-v${VERSION}-full.zip', $workflow);
        self::assertStringContainsString('forwext-v${VERSION}-update.zip', $workflow);
        self::assertStringContainsString('forwext-vX.Y.Z-full.zip', $policy);
        self::assertStringContainsString('forwext-vX.Y.Z-update.zip', $policy);
    }

    public function testUpdateManifestCarriesTheRequiredUpgradeContract(): void
    {
        $workflow = $this->read('.github/workflows/build-install-package.yml');

        foreach ([
            '"source_version"',
            '"target_version"',
            '"add"',
            '"replace"',
            '"delete"',
            '"preserve"',
            '"migrations"',
            '"rebuild"',
            '"checksum"',
        ] as $requiredField) {
            self::assertStringContainsString($requiredField, $workflow, $requiredField . ' missing from update manifest.');
        }

        self::assertStringContainsString('update-manifest.json', $workflow);
        self::assertStringContainsString('sha256', $workflow);
        self::assertStringContainsString('key=lambda path: path.encode("utf-8")', $workflow);
        self::assertStringContainsString('UpdateManifestTest', $this->read('tests/Unit/Core/Update/UpdateManifestTest.php'));
    }

    public function testLegacyInstallPackageCanOnlyBeReadAsPredecessorCompatibility(): void
    {
        $workflow = $this->read('.github/workflows/build-install-package.yml');

        self::assertStringContainsString("--pattern 'forwext-*-install.zip'", $workflow);
        self::assertStringContainsString('Previous release uses a legacy install.zip asset name', $workflow);
        self::assertStringNotContainsString('zip -rq "forwext-${VERSION}-install.zip"', $workflow);
    }

    public function testPreservedHtaccessFilesAreRepairedForBothSupportedDocumentRoots(): void
    {
        $workflow = $this->read('.github/workflows/build-install-package.yml');
        $installer = $this->read('core/Install/InstallationService.php');
        $runtime = $this->read('public/index.php');

        self::assertStringContainsString("--exclude '/.htaccess'", $workflow);
        self::assertStringContainsString("--exclude 'public/.htaccess'", $workflow);
        self::assertStringContainsString("\$this->projectRoot . '/.htaccess'", $installer);
        self::assertStringContainsString('ensureRootRouting()', $installer);
        self::assertStringContainsString("\$this->projectRoot . '/public/.htaccess'", $installer);
        self::assertStringContainsString("\$root . '/.htaccess'", $runtime);
        self::assertStringContainsString('ensureRootRouting()', $runtime);
        self::assertStringContainsString("\$root . '/public/.htaccess'", $runtime);
    }

    public function testWorkflowVerifiesBuiltArchiveAndPayloadIntegrity(): void
    {
        $workflow = $this->read('.github/workflows/build-install-package.yml');

        self::assertStringContainsString('Verify full and update package integrity', $workflow);
        self::assertStringContainsString('sha256sum -c "forwext-v${VERSION}-full.zip.sha256"', $workflow);
        self::assertStringContainsString('zipfile.ZipFile', $workflow);
        self::assertStringContainsString('Windows extraction safety limit (180 chars)', $workflow);
        self::assertStringContainsString('len(path.relative_to(root).as_posix()) > 180', $workflow);
        self::assertStringContainsString('Update ZIP payload must contain exactly the manifest add+replace files.', $workflow);
        self::assertStringContainsString('Update source must be immediate predecessor', $workflow);
        self::assertStringContainsString('config/generated.php', $workflow);
        self::assertStringContainsString('storage/secrets/**', $workflow);
        self::assertStringContainsString('package_path("index.php")', $workflow);
        self::assertStringContainsString('package_path("public/assets/admin.css")', $workflow);
        self::assertStringContainsString('Smoke packaged web installer', $workflow);
        self::assertStringContainsString('check_installer "/install.php"', $workflow);
        self::assertStringContainsString('check_installer "/public/install.php"', $workflow);
    }

    public function testMergedVersionBumpsPublishOnlyAfterIndependentCiAndUpgradeRehearsal(): void
    {
        $workflow = $this->read('.github/workflows/build-install-package.yml');
        $matrix = $this->read('.github/workflows/qualification-matrix.yml');

        self::assertStringContainsString('actions: read', $workflow);
        self::assertStringContainsString('git diff --name-only "$GITHUB_SHA^1" "$GITHUB_SHA"', $workflow);
        self::assertStringContainsString('Rehearse differential update and preserve live-site state', $workflow);
        self::assertStringContainsString('tools/quality/verify-update-rehearsal.py', $workflow);
        self::assertStringContainsString('Require independent qualification gates before publishing', $workflow);
        foreach ([
            'Security qualification',
            'Database migration smoke',
            'Performance and observability qualification',
            'Qualification test matrix',
        ] as $gate) {
            self::assertStringContainsString('"' . $gate . '"', $workflow);
        }
        self::assertStringContainsString("python3 -m unittest discover -s tools/quality -p 'test_*.py'", $matrix);
        self::assertLessThan(
            strpos($workflow, 'Publish immutable GitHub Release'),
            strpos($workflow, 'Require independent qualification gates before publishing'),
        );
    }

    public function testRootFrontControllerDelegatesToPublicRuntime(): void
    {
        $entrypoint = $this->read('index.php');

        self::assertStringContainsString("declare(strict_types=1);", $entrypoint);
        self::assertStringContainsString("require __DIR__ . '/public/index.php';", $entrypoint);
    }

    public function testProductionPackageExcludesDeveloperFrontendAndExamples(): void
    {
        $workflow = $this->read('.github/workflows/build-install-package.yml');

        foreach ([
            "--exclude '.github/'",
            "--exclude 'tests/'",
            "--exclude 'docs/'",
            "--exclude 'tools/'",
            "--exclude 'frontend/'",
            "--exclude 'examples/'",
            "--exclude 'phpunit.xml.dist'",
            "--exclude 'phpstan.neon.dist'",
            "--exclude 'psalm.xml'",
        ] as $exclusion) {
            self::assertStringContainsString($exclusion, $workflow, $exclusion . ' missing from production package rules.');
        }
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 2) . '/' . $relativePath;
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Cannot read release policy file: ' . $relativePath);
        }

        return $contents;
    }
}
