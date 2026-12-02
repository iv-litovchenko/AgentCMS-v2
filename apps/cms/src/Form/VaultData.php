<?php

namespace App\Form;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class VaultData
{
    public string $name = '';

    public string $slug = '';

    public string $location = 'local';

    public ?UploadedFile $previewUpload = null;
}
