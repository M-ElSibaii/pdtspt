<?php

namespace App\Services;

/**
 * The picture of a product data template: uploads in public/img/pdt-uploads/<GUID>,
 * else the repository image public/img/<pdtNameEn>.png. See EntityImageService.
 */
class PdtImageService extends EntityImageService
{
    public const URL_DIR = 'img/pdt-uploads';
    protected const NAME_FIELD = 'pdtNameEn';
}
