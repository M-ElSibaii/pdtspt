<?php

namespace App\Services;

/**
 * The visual representation of a dictionary property: uploads in
 * public/img/property-uploads/<GUID>, else the repository image public/img/property/<GUID>.png.
 * Keyed by the dictionary GUID, which every version of the property and every template's
 * use of it (properties.GUID) share. See EntityImageService.
 */
class PropertyImageService extends EntityImageService
{
    public const URL_DIR = 'img/property-uploads';
    public const REPO_DIR = 'img/property';
}
