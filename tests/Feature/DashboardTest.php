<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tablero de inicio del ERP: lo de cada módulo al que el usuario tiene acceso. */
class DashboardTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $org;

    private User $duena;

    protected function setUp(): void
    {
        parent::setUp();
        $plan = Plan::create(['key' => 'tablero-'.uniqid(), 'name' => 'Tablero', 'modules' => ['crm', 'cfdi', 'inventario'], 'activo' => false, 'visible' => false]);
        $this->org = Organization::create(['name' => 'Tienda '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active', 'is_active' => true]);
        $this->duena = User::create(['name' => 'Ana López', 'email' => uniqid().'@tablero.test', 'password' => bcrypt('x'), 'organization_id' => $this->org->id]);
        $this->org->update(['owner_id' => $this->duena->id]);
    }

    private function producto(string $nombre, int $stock, int $minimo, string $unidad = 'pieza'): int
    {
        $id = DB::table('products')->insertGetId(['organization_id' => $this->org->id, 'codigo' => uniqid(), 'nombre' => $nombre,
            'precio_venta' => 50, 'stock_minimo' => $minimo, 'unidad_medida' => $unidad]);

        return DB::table('product_variants')->insertGetId(['organization_id' => $this->org->id, 'product_id' => $id, 'sku' => uniqid(),
            'precio_venta' => 50, 'stock_actual' => $stock]);
    }

    public function test_muestra_ventas_existencias_y_crm_del_negocio(): void
    {
        $this->assertSame(route('dashboard'), $this->duena->inicio());
        $this->actingAs($this->duena);

        $cafe = $this->producto('Café de olla', 10, 2);
        $this->producto('Pan dulce', 0, 0);
        $this->producto('Azúcar', 3, 5);
        $this->producto('Asesoría', 0, 0, 'servicio');
        foreach ([['completada', 116], ['completada', 232], ['pendiente', 999]] as [$estatus, $total]) {
            $v = Sale::create(['folio' => 'V-'.uniqid(), 'estatus' => $estatus, 'subtotal' => $total / 1.16, 'impuesto' => $total - $total / 1.16,
                'total' => $total, 'completada_at' => $estatus === 'completada' ? now() : null]);
            $v->items()->create(['product_variant_id' => $cafe, 'cantidad' => 2, 'precio_unitario' => $total / 2, 'importe' => $total, 'producto_nombre_snapshot' => 'Café de olla']);
        }

        $etapa = CrmStage::paraOrganizacion($this->org->id)->first();
        $lead = Lead::create(['organization_id' => $this->org->id, 'stage_id' => $etapa->id, 'owner_id' => $this->duena->id,
            'nombre' => 'Prospecto', 'empresa' => 'Ferretería El Clavo', 'valor_estimado' => 15000]);
        CrmActivity::create(['organization_id' => $this->org->id, 'lead_id' => $lead->id, 'user_id' => $this->duena->id,
            'tipo' => 'llamada', 'descripcion' => 'Llamar para cotizar', 'programada_at' => now()->subDay()]);

        $r = $this->get(route('dashboard'))->assertOk()
            ->assertSee(__('Hola, :nombre', ['nombre' => 'Ana']))
            ->assertSee('$348.00')                       // ventas de hoy, sin la pendiente
            ->assertSee('$174.00')                       // ticket promedio
            ->assertSee('Café de olla')                  // lo más vendido
            ->assertSee('Pan dulce')->assertSee('Azúcar') // por surtir
            ->assertDontSee('Asesoría')                  // los servicios no llevan existencias
            ->assertSee('Llamar para cotizar')->assertSee('Ferretería El Clavo')
            ->assertSee(trans_choice(':n atrasado|:n atrasados', 1, ['n' => 1]));
        $this->assertSame(2, $r->viewData('stock')['total']);
        $this->assertSame(1, $r->viewData('crm')['abiertos']);
    }

    public function test_solo_ve_lo_de_su_perfil_y_su_plan(): void
    {
        Role::paraOrganizacion($this->org->id);
        $rol = fn ($nombre) => Role::deOrganizacion($this->org->id)->where('nombre', $nombre)->firstOrFail()->id;

        // Un vendedor: CRM y clientes, sin ventas ni existencias
        $vendedor = User::create(['name' => 'Vendedor', 'email' => uniqid().'@tablero.test', 'password' => bcrypt('x'),
            'organization_id' => $this->org->id, 'role_id' => $rol('Vendedor')]);
        $r = $this->actingAs($vendedor)->get(route('dashboard'))->assertOk();
        $this->assertNotNull($r->viewData('crm'));
        $this->assertNull($r->viewData('ventas'));
        $this->assertNull($r->viewData('stock'));

        // En plan gratis no salen los módulos Premium
        $this->org->update(['plan' => 'gratis', 'subscription_status' => 'free']);
        $r = $this->actingAs($this->duena->fresh())->get(route('dashboard'))->assertOk();
        $this->assertNull($r->viewData('crm'));
        $this->assertNull($r->viewData('ventas'));
        $this->assertNotNull($r->viewData('clientes'));
    }
}
