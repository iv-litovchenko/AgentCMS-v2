<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\VaultService;
use App\Service\VaultShieldSecretService;
use PHPUnit\Framework\TestCase;

final class VaultShieldSecretServiceTest extends TestCase
{
    public function testSealAndRevealRoundTrip(): void
    {
        $tmpVaultsRoot = sys_get_temp_dir() . '/acms-shield-test-' . uniqid('', true);
        mkdir($tmpVaultsRoot, 0777, true);
        file_put_contents($tmpVaultsRoot . '/acms-master-password.txt', 'test-master');

        $vaultService = $this->createMock(VaultService::class);
        $vaultService->method('getVaultsRootDirectory')->willReturn($tmpVaultsRoot);

        $service = new VaultShieldSecretService($vaultService);
        $plain = "mail@test.ru\n\u{1F6E1}\u{FE0F}(s3cret-pass)";
        $sealed = $service->sealFileContentForDisk('demo', $plain);
        $this->assertStringNotContainsString('s3cret-pass', $sealed);
        $this->assertStringContainsString('acms-encrypt-v1:', $sealed);

        $revealed = $service->revealFileContentForUi('demo', $sealed);
        $this->assertSame($plain, $revealed);

        unlink($tmpVaultsRoot . '/acms-master-password.txt');
        rmdir($tmpVaultsRoot);
    }

    public function testSealAndRevealPreservesMaskSuffix(): void
    {
        $tmpVaultsRoot = sys_get_temp_dir() . '/acms-shield-test-' . uniqid('', true);
        mkdir($tmpVaultsRoot, 0777, true);
        file_put_contents($tmpVaultsRoot . '/acms-master-password.txt', 'test-master');

        $vaultService = $this->createMock(VaultService::class);
        $vaultService->method('getVaultsRootDirectory')->willReturn($tmpVaultsRoot);

        $service = new VaultShieldSecretService($vaultService);
        $plain = "\u{1F6E1}\u{FE0F}(1030200000220010|s4e4)";
        $sealed = $service->sealFileContentForDisk('demo', $plain);
        $this->assertStringNotContainsString('1030200000220010', $sealed);
        $this->assertStringContainsString('|s4e4', $sealed);

        $revealed = $service->revealFileContentForUi('demo', $sealed);
        $this->assertSame($plain, $revealed);

        unlink($tmpVaultsRoot . '/acms-master-password.txt');
        rmdir($tmpVaultsRoot);
    }

    public function testSealAndRevealPreservesAliasSuffix(): void
    {
        $tmpVaultsRoot = sys_get_temp_dir() . '/acms-shield-test-' . uniqid('', true);
        mkdir($tmpVaultsRoot, 0777, true);
        file_put_contents($tmpVaultsRoot . '/acms-master-password.txt', 'test-master');

        $vaultService = $this->createMock(VaultService::class);
        $vaultService->method('getVaultsRootDirectory')->willReturn($tmpVaultsRoot);

        $service = new VaultShieldSecretService($vaultService);
        $plain = "\u{1F3AD}(Иванова Анна Сергеевна|Моя сестра, любимая младшая сестра)";
        $sealed = $service->sealFileContentForDisk('demo', $plain);
        $this->assertStringNotContainsString('Иванова', $sealed);
        $this->assertStringContainsString('Моя сестра, любимая младшая сестра', $sealed);

        $revealed = $service->revealFileContentForUi('demo', $sealed);
        $this->assertSame($plain, $revealed);

        $forAi = $service->substituteAliasMarkersForContext($sealed);
        $this->assertStringContainsString('Моя сестра, любимая младшая сестра', $forAi);
        $this->assertStringNotContainsString('Иванова', $forAi);

        unlink($tmpVaultsRoot . '/acms-master-password.txt');
        rmdir($tmpVaultsRoot);
    }

    public function testRevealSealedMarkerInnerForAjax(): void
    {
        $tmpVaultsRoot = sys_get_temp_dir() . '/acms-shield-test-' . uniqid('', true);
        mkdir($tmpVaultsRoot, 0777, true);
        file_put_contents($tmpVaultsRoot . '/acms-master-password.txt', 'test-master');

        $vaultService = $this->createMock(VaultService::class);
        $vaultService->method('getVaultsRootDirectory')->willReturn($tmpVaultsRoot);

        $service = new VaultShieldSecretService($vaultService);
        $plainInner = 'YL>I~2(vU$GvT|s4e4';
        $sealedDoc = $service->sealFileContentForDisk('demo', "\u{1F6E1}\u{FE0F}(" . $plainInner . ')');
        $this->assertStringContainsString('acms-encrypt-v1:', $sealedDoc);

        if (!preg_match('/\x{1F6E1}\x{FE0F}?\s*\(([^)]+)\)/u', $sealedDoc, $m)) {
            self::fail('marker missing');
        }
        $revealed = $service->revealSealedMarkerInner('shield', $m[1]);
        self::assertNotNull($revealed);
        self::assertSame('YL>I~2(vU$GvT', $revealed['value']);

        unlink($tmpVaultsRoot . '/acms-master-password.txt');
        rmdir($tmpVaultsRoot);
    }

    public function testDecryptUserSuppliedCipherTextFromBlob(): void
    {
        $tmpVaultsRoot = sys_get_temp_dir() . '/acms-shield-test-' . uniqid('', true);
        mkdir($tmpVaultsRoot, 0777, true);
        file_put_contents($tmpVaultsRoot . '/acms-master-password.txt', 'test-master');

        $vaultService = $this->createMock(VaultService::class);
        $vaultService->method('getVaultsRootDirectory')->willReturn($tmpVaultsRoot);

        $service = new VaultShieldSecretService($vaultService);
        $plain = 'secret-value-123';
        $sealedDoc = $service->sealFileContentForDisk('demo', "\u{1F6E1}\u{FE0F}(" . $plain . ')');
        if (!preg_match('/acms-encrypt-v1:[A-Za-z0-9+/=]+/', $sealedDoc, $blobMatch)) {
            self::fail('blob missing');
        }
        $decrypted = $service->decryptUserSuppliedCipherText($blobMatch[0]);
        self::assertSame($plain, $decrypted);

        unlink($tmpVaultsRoot . '/acms-master-password.txt');
        rmdir($tmpVaultsRoot);
    }
}