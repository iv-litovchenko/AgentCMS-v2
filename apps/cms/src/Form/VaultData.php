<?php

namespace App\Form;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class VaultData
{
    public string $name = '';

    public string $description = '';

    public string $slug = '';

    public string $location = 'local';

    public string $access = 'private';

    public string $status = 'open';

    public int $sort_order = 0;

    public ?UploadedFile $previewUpload = null;
}
