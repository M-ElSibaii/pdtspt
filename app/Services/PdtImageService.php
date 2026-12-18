<?php

namespace App\Services;

/**
 * The picture of a product data template: an upload in public/img/pdt-uploads/<GUID>,
 * else the repository image public/img/pdt/<GUID>.png. See EntityImageService.
 */
class PdtImageService extends EntityImageService
{
    public const URL_DIR = 'img/pdt-uploads';
    public const REPO_DIR = 'img/pdt';
}
