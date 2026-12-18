<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class productdatatemplates extends Model
{
    /**
     * Expose the canonical identifier on every serialized record, and the category label
     * in both languages next to the category code.
     */
    protected $appends = ['uri', 'category_label_en', 'category_label_pt'];

    /** The category label in the current app locale (pt => Portuguese, otherwise English). */
    public function getCategoryLabelAttribute(): ?string
    {
        return \App\Support\PdtCategory::label($this->attributes['categoryCode'] ?? null);
    }

    public function getCategoryLabelEnAttribute(): ?string
    {
        return \App\Support\PdtCategory::label($this->attributes['categoryCode'] ?? null, 'en');
    }

    public function getCategoryLabelPtAttribute(): ?string
    {
        return \App\Support\PdtCategory::label($this->attributes['categoryCode'] ?? null, 'pt');
    }

    /**
     * API shape: the field stays named `category`, its value is the code from categoryCode.
     * The old ENUM column (present until migration B drops it) is never serialized.
     */
    public function toArray()
    {
        $out = [];
        foreach (parent::toArray() as $key => $value) {
            if ($key === \App\Support\PdtCategory::LEGACY_COLUMN) {
                continue;
            }
            if ($key === \App\Support\PdtCategory::COLUMN) {
                $key = 'category';
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /**
     * The record's canonical PDTs.pt identifier, appended to every serialization so
     * each record the API returns carries the URI it is known by. Built by UriService;
     * null when the record has no usable name (reported by `php artisan uri:check`).
     */
    public function getUriAttribute(): ?string
    {
        try {
            return \App\Services\UriService::build(\App\Services\UriService::DATA_TEMPLATE, $this);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected $table = 'productdatatemplates';
    protected $primaryKey = 'Id';
    public $timestamps = false;
    use HasFactory;
    public function properties()
    {
        return $this->hasMany(Properties::class);
    }
    public function groupofproperties()
    {
        return $this->hasMany(GroupOfProperties::class, 'pdtId', 'Id');
    }
    public function referencedocuments()
    {
        return $this->hasOne(ReferenceDocuments::class, 'referenceDocumentGUID', 'GUID');
    }
}
