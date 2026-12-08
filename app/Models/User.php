<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    /**
     * Valores por omisión en memoria. La base ya pone activo = true, pero un
     * User::create() recién hecho no la relee: sin esto, `activo` valdría null
     * y el middleware lo tomaría por desactivado.
     */
    protected $attributes = [
        'activo' => true,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'organization_id',
        'is_superadmin',
        'last_login_at',
        'login_count',
        'theme',
        'locale',
        'role_id',
        'activo',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function isSuperadmin(): bool
    {
        return (bool) $this->is_superadmin;
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'dos_pasos_secreto',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'respuestas_vistas_at' => 'datetime',
        'is_superadmin' => 'boolean',
        'password' => 'hashed',
        'theme' => \App\Support\Theme::class,
        'locale' => \App\Support\Locale::class,
        'activo' => 'boolean',
        'dos_pasos_secreto' => \App\Casts\EnBoveda::class,
        'dos_pasos_at' => 'datetime',
        'resumen_despacho' => 'boolean',
    ];

    /* -------------------- Perfil y accesos -------------------- */

    /** Módulos que tienen algo en el tablero de inicio (`DashboardController`). */
    private const EN_EL_TABLERO = ['crm', 'pos', 'ventas', 'productos', 'inventario', 'clientes', 'cfdi'];

    /** Sin nada en el tablero: la pantalla de inicio de cada módulo, en el orden en que se prefiere caer. */
    private const INICIO_POR_MODULO = [
        'crm' => 'crm.pendientes',
        'pos' => 'pos.index',
        'ventas' => 'sales.index',
        'productos' => 'productos.index',
        'inventario' => 'inventario.index',
        'clientes' => 'clientes.index',
        'proveedores' => 'proveedores.index',
        'contabilidad' => 'facturas.index',
    ];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function esDueno(): bool
    {
        return $this->organization_id !== null && $this->organization?->owner_id === $this->id;
    }

    /**
     * Todo acceso: superadmin, dueño, perfil de administrador, o quien no tiene
     * perfil (los usuarios de antes de que existieran los perfiles).
     */
    public function esAdmin(): bool
    {
        return $this->isSuperadmin() || $this->esDueno() || $this->role_id === null || (bool) $this->role?->es_admin;
    }

    /** @return list<string> */
    public function modulos(): array
    {
        return $this->esAdmin() ? array_keys(Role::MODULOS) : ($this->role?->modulos() ?? []);
    }

    public function tieneDosPasos(): bool
    {
        return $this->dos_pasos_at !== null && $this->dos_pasos_secreto !== null;
    }

    /** Revisa el código de la app de autenticación; un código usado no vuelve a servir. */
    public function codigoDosPasosValido(?string $codigo): bool
    {
        $paso = $this->tieneDosPasos() ? \App\Support\Totp::verificar($this->dos_pasos_secreto, (string) $codigo, $this->dos_pasos_paso) : null;
        if ($paso === null) {
            return false;
        }
        $this->forceFill(['dos_pasos_paso' => $paso])->save();

        return true;
    }

    public function puede(string $modulo): bool
    {
        return in_array($modulo, $this->modulos(), true);
    }

    public function veSoloSusProspectos(): bool
    {
        return ! $this->esAdmin() && (bool) $this->role?->veSoloSusProspectos();
    }

    /** A dónde mandarlo al entrar: la primera sección a la que tiene acceso. */
    public function inicio(): string
    {
        if ($this->isSuperadmin()) {
            return route('superadmin.dashboard');
        }

        // Un despacho sin CRM en su plan empieza en sus clientes contables
        $org = $this->organization;
        if ($org?->allowsModule('despacho') && ! $org->allowsModule('crm') && $this->puede('contabilidad')) {
            return route('despacho.index');
        }

        // Si el tablero de inicio le muestra algo, empieza ahí
        if (array_intersect(self::EN_EL_TABLERO, $this->modulos())) {
            return route('dashboard');
        }

        foreach (self::INICIO_POR_MODULO as $modulo => $ruta) {
            if ($this->puede($modulo)) {
                return route($ruta);
            }
        }

        return route('profile.edit');
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }
}
