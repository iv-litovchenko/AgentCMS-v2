<?php

namespace App\Controller;

use App\Service\SlugGenerator;
use App\Service\TypeSchemaRegistry;
use App\Service\VaultDiskNodeEditService;
use App\Service\VaultNodeScanner;
use App\Service\VaultService;
use App\Service\VaultShieldSecretService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class VaultDiskNodeAjaxController extends AbstractController
{
    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    private VaultDiskNodeEditService $vaultDiskNodeEditService;

    private SlugGenerator $slugGenerator;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private VaultShieldSecretService $vaultShieldSecretService;

    public function __construct(
        VaultService $vaultService,
        VaultNodeScanner $vaultNodeScanner,
        VaultDiskNodeEditService $vaultDiskNodeEditService,
        SlugGenerator $slugGenerator,
        TypeSchemaRegistry $typeSchemaRegistry,
        VaultShieldSecretService $vaultShieldSecretService
    ) {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->vaultDiskNodeEditService = $vaultDiskNodeEditService;
        $this->slugGenerator = $slugGenerator;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->vaultShieldSecretService = $vaultShieldSecretService;
    }

    private const SHIELD_REVEAL_CSRF_ID = 'vault_shield_reveal';

    #[Route('/ajax/vault/shield-reveal', name: 'ajax_vault_shield_reveal', methods: ['POST'])]
    public function shieldReveal(Request $request): Response
    {
        if (!$this->isAjaxRequest($request)) {
            return new JsonResponse(['error' => 'Ожидается AJAX-запрос.'], Response::HTTP_BAD_REQUEST);
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid(self::SHIELD_REVEAL_CSRF_ID, $token)) {
            return new JsonResponse(['error' => 'Неверный CSRF-токен.'], Response::HTTP_FORBIDDEN);
        }

        $vaultSlug = trim($request->request->getString('vault_slug'));
        if (!$this->slugGenerator->isValidSlug($vaultSlug)) {
            return new JsonResponse(['error' => 'Некорректное хранилище.'], Response::HTTP_BAD_REQUEST);
        }

        $vault = $this->vaultService->findBySlug($vaultSlug);
        if ($vault === null) {
            return new JsonResponse(['error' => 'Хранилище не найдено.'], Response::HTTP_NOT_FOUND);
        }

        $kind = trim($request->request->getString('kind'));
        if ($kind !== 'shield' && $kind !== 'alias') {
            return new JsonResponse(['error' => 'Некорректный тип маркера.'], Response::HTTP_BAD_REQUEST);
        }

        $inner = $request->request->getString('inner');
        if (trim($inner) === '') {
            return new JsonResponse(['error' => 'Пустой маркер.'], Response::HTTP_BAD_REQUEST);
        }

        $revealed = $this->vaultShieldSecretService->revealSealedMarkerInner($kind, $inner);
        if ($revealed === null) {
            return new JsonResponse(['error' => 'Не удалось расшифровать.'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['value' => $revealed['value']]);
    }

    #[Route('/ajax/vault/shield-decrypt', name: 'ajax_vault_shield_decrypt', methods: ['POST'])]
    public function shieldDecryptPayload(Request $request): Response
    {
        if (!$this->isAjaxRequest($request)) {
            return new JsonResponse(['error' => 'Ожидается AJAX-запрос.'], Response::HTTP_BAD_REQUEST);
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid(self::SHIELD_REVEAL_CSRF_ID, $token)) {
            return new JsonResponse(['error' => 'Неверный CSRF-токен.'], Response::HTTP_FORBIDDEN);
        }

        $payload = $request->request->getString('payload');
        if (trim($payload) === '') {
            return new JsonResponse(['error' => 'Вставьте зашифрованную строку.'], Response::HTTP_BAD_REQUEST);
        }

        $plain = $this->vaultShieldSecretService->decryptUserSuppliedCipherText($payload);
        if ($plain === null) {
            return new JsonResponse(['error' => 'Не удалось расшифровать. Проверьте строку и мастер-ключ.'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['value' => $plain]);
    }

    #[Route('/ajax/vault/disk-node/preview', name: 'ajax_vault_disk_node_preview_upload', methods: ['POST'])]
    public function uploadDiskNodePreview(Request $request): Response
    {
        if (!$this->isAjaxRequest($request)) {
            return new JsonResponse(['error' => 'Ожидается AJAX-запрос.'], Response::HTTP_BAD_REQUEST);
        }

        $vaultSlug = trim($request->request->getString('vault_slug'));
        if (!$this->slugGenerator->isValidSlug($vaultSlug)) {
            return new JsonResponse(['error' => 'Некорректное хранилище.'], Response::HTTP_BAD_REQUEST);
        }

        $diskPath = trim(str_replace('\\', '/', $request->request->getString('disk_node_path')), '/');
        if ($diskPath === '_') {
            $diskPath = '';
        }

        $csrfId = $this->vaultDiskNodeEditService->resolveCsrfTokenId($diskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            return new JsonResponse(['error' => 'Неверный CSRF-токен.'], Response::HTTP_FORBIDDEN);
        }

        $vault = $this->vaultService->findBySlug($vaultSlug);
        if ($vault === null) {
            return new JsonResponse(['error' => 'Хранилище не найдено.'], Response::HTTP_NOT_FOUND);
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
        if ($diskNode === null) {
            return new JsonResponse(['error' => 'Узел не найден.'], Response::HTTP_NOT_FOUND);
        }

        $editMode = $this->vaultDiskNodeEditService->resolveEditMode($diskNode);
        if ($editMode !== VaultDiskNodeEditService::MODE_NODE_MANIFEST
            && $editMode !== VaultDiskNodeEditService::MODE_MARKDOWN) {
            return new JsonResponse(['error' => 'Превью недоступно для этого типа файла.'], Response::HTTP_BAD_REQUEST);
        }

        $uploaded = $request->files->get('disk_node_preview_upload');
        if (!$uploaded instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Выберите изображение.'], Response::HTTP_BAD_REQUEST);
        }
        if ($uploaded->getError() === UPLOAD_ERR_NO_FILE) {
            return new JsonResponse(['error' => 'Файл не передан.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $basename = $this->vaultDiskNodeEditService->uploadPreviewImage(
                $vaultSlug,
                $diskPath,
                $diskNode,
                $uploaded
            );
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $previewSrc = $this->generateUrl(
            'vault_disk_node_preview',
            [
                'slug' => $vaultSlug,
                'nodePath' => $diskPath,
                'filename' => $basename,
            ],
            UrlGeneratorInterface::ABSOLUTE_PATH
        );

        return new JsonResponse([
            'ok' => true,
            'basename' => $basename,
            'preview_src' => $previewSrc,
        ]);
    }

    #[Route('/ajax/vault/disk-node/body-paste', name: 'ajax_vault_disk_node_body_paste', methods: ['POST'])]
    public function uploadDiskNodeBodyPaste(Request $request): Response
    {
        if (!$this->isAjaxRequest($request)) {
            return new JsonResponse(['error' => 'Ожидается AJAX-запрос.'], Response::HTTP_BAD_REQUEST);
        }

        $vaultSlug = trim($request->request->getString('vault_slug'));
        if (!$this->slugGenerator->isValidSlug($vaultSlug)) {
            return new JsonResponse(['error' => 'Некорректное хранилище.'], Response::HTTP_BAD_REQUEST);
        }

        $diskPath = trim(str_replace('\\', '/', $request->request->getString('disk_node_path')), '/');
        if ($diskPath === '_') {
            $diskPath = '';
        }

        $csrfId = $this->vaultDiskNodeEditService->resolveCsrfTokenId($diskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            return new JsonResponse(['error' => 'Неверный CSRF-токен.'], Response::HTTP_FORBIDDEN);
        }

        $vault = $this->vaultService->findBySlug($vaultSlug);
        if ($vault === null) {
            return new JsonResponse(['error' => 'Хранилище не найдено.'], Response::HTTP_NOT_FOUND);
        }

        $diskNode = $this->vaultDiskNodeEditService->resolveDiskNodeForBodyPaste($vaultSlug, $diskPath);
        if ($diskNode === null) {
            return new JsonResponse(['error' => 'Узел не найден.'], Response::HTTP_NOT_FOUND);
        }

        $editMode = $this->vaultDiskNodeEditService->resolveEditMode($diskNode);
        if ($editMode !== VaultDiskNodeEditService::MODE_NODE_MANIFEST
            && $editMode !== VaultDiskNodeEditService::MODE_MARKDOWN) {
            return new JsonResponse(['error' => 'Вставка в тело недоступна для этого файла.'], Response::HTTP_BAD_REQUEST);
        }

        $uploaded = $request->files->get('disk_node_body_paste_upload');
        if (!$uploaded instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Файл не передан.'], Response::HTTP_BAD_REQUEST);
        }
        if ($uploaded->getError() === UPLOAD_ERR_NO_FILE) {
            return new JsonResponse(['error' => 'Файл не передан.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $result = $this->vaultDiskNodeEditService->uploadBodyPastedFile(
                $vaultSlug,
                $diskPath,
                $diskNode,
                $uploaded
            );
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return new JsonResponse(array_merge(['ok' => true], $result));
    }

    #[Route('/ajax/vault/disk-node/acms-status', name: 'ajax_vault_disk_node_acms_status', methods: ['POST'])]
    public function patchDiskNodeAcmsStatus(Request $request): Response
    {
        if (!$this->isAjaxRequest($request)) {
            return new JsonResponse(['error' => 'Ожидается AJAX-запрос.'], Response::HTTP_BAD_REQUEST);
        }

        $vaultSlug = trim($request->request->getString('vault_slug'));
        if (!$this->slugGenerator->isValidSlug($vaultSlug)) {
            return new JsonResponse(['error' => 'Некорректное хранилище.'], Response::HTTP_BAD_REQUEST);
        }

        $diskPath = trim(str_replace('\\', '/', $request->request->getString('disk_node_path')), '/');
        if ($diskPath === '_') {
            $diskPath = '';
        }
        if ($diskPath === '') {
            return new JsonResponse(['error' => 'Не указан путь узла.'], Response::HTTP_BAD_REQUEST);
        }

        $status = $this->resolvePostedAcmsStatus($request, $vaultSlug);
        if ($status === '') {
            return new JsonResponse(['error' => 'Некорректный статус.'], Response::HTTP_BAD_REQUEST);
        }

        $csrfId = $this->vaultDiskNodeEditService->resolveCsrfTokenId($diskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            return new JsonResponse(['error' => 'Неверный CSRF-токен.'], Response::HTTP_FORBIDDEN);
        }

        $vault = $this->vaultService->findBySlug($vaultSlug);
        if ($vault === null) {
            return new JsonResponse(['error' => 'Хранилище не найдено.'], Response::HTTP_NOT_FOUND);
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $diskPath);
        if ($diskNode === null) {
            return new JsonResponse(['error' => 'Узел не найден.'], Response::HTTP_NOT_FOUND);
        }

        try {
            $this->vaultDiskNodeEditService->patchAcmsStatus($vaultSlug, $diskPath, $diskNode, $status);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $markers = $this->typeSchemaRegistry->resolveAcmsStatusMarkers($status, $vaultSlug);
        $emoji = '⚪';
        if (isset($markers['emoji']) && is_string($markers['emoji']) && $markers['emoji'] !== '') {
            $emoji = $markers['emoji'];
        }
        $label = $status;
        if (isset($markers['label']) && is_string($markers['label']) && $markers['label'] !== '') {
            $label = $markers['label'];
        }
        $sortStatus = $status;
        if ($sortStatus === '') {
            $sortStatus = 'none';
        }

        return new JsonResponse([
            'ok' => true,
            'status' => $status,
            'emoji' => $emoji,
            'label' => $label,
            'sort_status' => $sortStatus,
        ]);
    }

    private function resolvePostedAcmsStatus(Request $request, string $vaultSlug): string
    {
        $status = trim($request->request->getString('acms_status'));
        if ($status === '') {
            return '';
        }

        foreach ($this->typeSchemaRegistry->listAcmsStatusChoices($vaultSlug) as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (!isset($row['key']) || !is_string($row['key'])) {
                continue;
            }
            if ($row['key'] === $status) {
                return $status;
            }
        }

        return '';
    }

    private function isAjaxRequest(Request $request): bool
    {
        if ($request->isXmlHttpRequest()) {
            return true;
        }

        $accept = $request->headers->get('Accept');
        if (is_string($accept) && str_contains($accept, 'application/json')) {
            return true;
        }

        return false;
    }
}