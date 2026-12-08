<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Respaldo de CONTPAQi (.bak de SQL Server, o comprimido) que el despacho
 * sube en partes para que soporte lo restaure y migre la contabilidad. El
 * archivo vive en el disco local, fuera de lo público, y se borra a los
 * `DIAS_ARCHIVO` días de terminar o rechazar (`contpaqi:limpiar`).
 */
class MigracionContpaqi extends Model
{
    protected $table = 'migraciones_contpaqi';

    public const TOPE_BYTES = 2 * 1024 ** 3;

    public const PARTE_BYTES = 5 * 1024 ** 2;

    public const EXTENSIONES = ['bak', 'zip', '7z', 'rar'];

    public const DIAS_ARCHIVO = 30;

    public const ESTADOS = [
        'subiendo' => 'Subiendo', 'recibida' => 'Recibida', 'en_proceso' => 'En proceso',
        'terminada' => 'Terminada', 'rechazada' => 'No se pudo migrar',
    ];

    protected $fillable = ['organization_id', 'contribuyente_id', 'user_id', 'nombre_archivo', 'tamano', 'recibido', 'ruta', 'tipo',
        'estado', 'comentario', 'nota', 'consentimiento_at', 'consentimiento_ip', 'terminada_at', 'archivo_borrado_at'];

    protected $casts = ['consentimiento_at' => 'datetime', 'terminada_at' => 'datetime', 'archivo_borrado_at' => 'datetime'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function abierta(): bool
    {
        return in_array($this->estado, ['subiendo', 'recibida', 'en_proceso'], true);
    }

    public function tieneArchivo(): bool
    {
        return ! $this->archivo_borrado_at && Storage::disk('local')->exists($this->ruta);
    }

    public function borrarArchivo(): void
    {
        Storage::disk('local')->delete($this->ruta);
        $this->update(['archivo_borrado_at' => now()]);
    }

    /** Qué es el archivo por sus primeros bytes: respaldo de SQL Server (MTF "TAPE"), ZIP, 7z o RAR. */
    public static function detectarTipo(string $inicio): string
    {
        return match (true) {
            str_starts_with($inicio, 'TAPE') => 'sqlserver',
            str_starts_with($inicio, "PK\x03\x04") => 'zip',
            str_starts_with($inicio, "7z\xBC\xAF\x27\x1C") => '7z',
            str_starts_with($inicio, 'Rar!') => 'rar',
            default => 'desconocido',
        };
    }

    public static function humano(int $bytes): string
    {
        return $bytes >= 1024 ** 3 ? number_format($bytes / 1024 ** 3, 2).' GB' : number_format($bytes / 1024 ** 2, 1).' MB';
    }
}
