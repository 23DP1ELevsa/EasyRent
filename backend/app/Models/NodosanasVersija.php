<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class NodosanasVersija extends Model
{
    protected $table = 'nodosanas_versija';

    protected $primaryKey = 'versija_id';

    public $timestamps = false;

    protected $visible = ['versija', 'sha256', 'pdf_sha256'];

    protected $casts = ['saturs' => 'encrypted', 'pdf' => 'encrypted', 'versija' => 'integer'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Immutable handover'));
        self::deleting(fn () => throw new \LogicException('Immutable handover'));
    }

    public function snapshot(): array
    {
        $json = $this->saturs;
        abort_unless(hash_equals($this->sha256, hash('sha256', $json)), 409);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        abort_unless($data['id'] === (int) $this->rezervacija_id && $data['version'] === $this->versija, 409);

        return $data;
    }

    public function original(): string
    {
        $payload = $this->pdf;
        $bytes = substr($payload, 65);
        abort_unless(str_starts_with($payload, $this->sha256."\n")
            && hash_equals($this->pdf_sha256, hash('sha256', $bytes)), 409);

        return $bytes;
    }
}
