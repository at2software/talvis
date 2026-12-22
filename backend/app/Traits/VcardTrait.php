<?php

namespace App\Traits;

use App\Models\Vcard;
use Illuminate\Support\Carbon;

trait VcardTrait {
    private ?Vcard $_cached_vcard = null;

    public function setVcardAttribute(Vcard|string $value, $preservePhotos = true) {
        $vcard = ($value instanceof Vcard) ? $value : new Vcard($value);

        if ($preservePhotos && isset($this->attributes['vcard'])) {
            $oldVcard = new Vcard($this->attributes['vcard']);
            foreach ($oldVcard->getRows() as $row) {
                if ($row->getName() === 'PHOTO') {
                    $vcard->addRow($row);
                }
            }
        }

        $this->attributes['vcard'] = $vcard->toVCardString(false);
        $this->_cached_vcard       = $vcard;
    }
    public function setRawAttributes(array $attributes, $sync = false) {
        $this->_cached_vcard = null;
        return parent::setRawAttributes($attributes, $sync);
    }
    public function getVcardAttribute($value = null): Vcard {
        if ($this->_cached_vcard !== null) {
            return $this->_cached_vcard;
        }

        return $this->_cached_vcard = new Vcard($this->attributes['vcard'] ?? '');
    }
    public function birthday(): ?Carbon {
        $value = $this->vcard->getFirstValue('BDAY');
        if (! $value) {
            return null;
        }
        return rescue(fn () => Carbon::parse($value)->startOfDay(), null, false);
    }
    public function nextBirthday(Carbon $from): ?Carbon {
        if (! $birthday = $this->birthday()) {
            return null;
        }
        $next = Carbon::create($from->year, $birthday->month, $birthday->day);
        if ($next < $from) {
            $next->addYear();
        }
        return $next->startOfDay();
    }
    public function getNameAttribute() {
        return $this->vcard->getFirstValue('FN', 'unknown name');
    }
    public function getEmailAttribute(): ?string {
        return $this->vcard->getFirstValue('EMAIL');
    }
    public function setPhoto(string $filePath) {
        $size = @getimagesize($filePath);
        $file = file_get_contents($filePath);
        if (! $file || ! $size) {
            abort(422, 'error creating image');
        }
        $mime = $size['mime'];

        // WebP is not supported by many CardDAV, mail and chat clients - store it as PNG
        if ($mime === 'image/webp') {
            $file = self::convertWebpToPng($filePath);
            $mime = 'image/png';
        }

        $vcard = $this->vcard;

        $vcard->remove('PHOTO');

        $vcard->setProperty('PHOTO', base64_encode($file), [
            'ENCODING' => 'b',
            'TYPE'     => $mime,
        ]);

        $this->setVcardAttribute($vcard, false);
        $this->save();
        return $this;
    }
    private static function convertWebpToPng(string $filePath): string {
        $image = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filePath) : false;
        if (! $image) {
            abort(422, 'error creating image');
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok  = imagepng($image);
        $png = ob_get_clean();

        if (! $ok || ! $png) {
            abort(422, 'error creating image');
        }
        return $png;
    }

    // Deprecated - use $model->vcard->getAddressBookOnly() instead
    public function _getAddressBookVcard(): string {
        return $this->vcard->getAddressBookOnly();
    }

    // Deprecated - use $model->vcard->toCardArray($model) instead
    public function getAddressBookVcard(): array {
        return $this->vcard->toCardArray($this);
    }

    // Deprecated - use $model->vcard->compact()->toCardArray($model) instead
    public function getCompactVcard(): array {
        return $this->vcard->compact()->toCardArray($this);
    }
    public function image() {
        return $this->vcard->getPhotoResponse();
    }
}
