<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que un usuario hizo en la contabilidad de un contribuyente (lo anota `BitacoraDespacho`). */
class BitacoraContable extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'bitacora_contable';

    protected $fillable = ['organization_id', 'contribuyente_id', 'user_id', 'accion', 'detalle', 'ip'];

    /** Nombre de cada acción (la ruta que la hizo). */
    public const ACCIONES = [
        'despacho.importar' => 'Subió XML', 'despacho.traer-sat' => 'Trajo CFDI del SAT', 'despacho.contabilizar' => 'Contabilizó pendientes',
        'despacho.nomina' => 'Contabilizó recibos de nómina', 'despacho.cfdi.cuenta' => 'Eligió la cuenta de un CFDI',
        'despacho.cfdi.ignorar' => 'Apartó un CFDI', 'despacho.cfdi.reactivar' => 'Reactivó un CFDI', 'despacho.polizas.destroy' => 'Borró una póliza',
        'despacho.cuentas.store' => 'Agregó una cuenta', 'despacho.catalogo.giro' => 'Agregó las cuentas de un giro', 'despacho.catalogo.importar' => 'Importó el catálogo', 'despacho.contpaqi.importar' => 'Importó pólizas de CONTPAQi',
        'despacho.contpaqi.bak.iniciar' => 'Empezó a subir un respaldo de CONTPAQi', 'despacho.contpaqi.bak.parte' => 'Subió parte de un respaldo de CONTPAQi',
        'despacho.contpaqi.bak.listo' => 'Mandó un respaldo de CONTPAQi para migrar', 'despacho.contpaqi.bak.cancelar' => 'Canceló la migración de un respaldo de CONTPAQi',
        'despacho.saldos.store' => 'Capturó saldos iniciales', 'despacho.saldos.destroy' => 'Borró los saldos iniciales', 'despacho.cierre' => 'Hizo el cierre del ejercicio',
        'despacho.roles' => 'Cambió las cuentas de cada concepto', 'despacho.bancos.importar' => 'Subió un estado de cuenta',
        'despacho.bancos.emparejar' => 'Emparejó movimientos del banco', 'despacho.bancos.saldo' => 'Capturó el saldo del banco',
        'despacho.bancos.vincular' => 'Ligó un movimiento del banco', 'despacho.bancos.registrar' => 'Registró un movimiento del banco',
        'despacho.bancos.moneda' => 'Cambió la moneda de una cuenta de banco', 'despacho.bancos.divisas' => 'Capturó un importe en divisas',
        'despacho.bancos.desvincular' => 'Desligó un movimiento del banco', 'despacho.bancos.destroy' => 'Borró un movimiento del banco',
        'despacho.erp.marcar' => 'Cambió la operación del ERP', 'despacho.erp.sincronizar' => 'Trajo la operación del ERP',
        'despacho.erp.invitar' => 'Invitó al cliente a conectar su ERP', 'despacho.erp.desligar' => 'Desconectó el ERP del cliente',
        'despacho.impuestos.parametros' => 'Cambió los datos fiscales', 'despacho.cuotas.store' => 'Capturó cuotas patronales',
        'despacho.cuotas.destroy' => 'Borró cuotas patronales', 'despacho.efirma.store' => 'Guardó la e.firma', 'despacho.efirma.destroy' => 'Borró la e.firma',
        'despacho.descarga.store' => 'Pidió una descarga masiva', 'despacho.descarga.verificar' => 'Revisó una descarga masiva',
        'despacho.descarga.destroy' => 'Borró una descarga masiva', 'despacho.respaldo' => 'Descargó el respaldo',
        'despacho.cfdi.estatus' => 'Revisó el estatus de los CFDI en el SAT', 'despacho.cfdi.quitar' => 'Quitó un CFDI cancelado de la contabilidad',
        'despacho.cfdi.destino-iva' => 'Marcó a qué actos va el IVA de un gasto',
        'api.despacho.cfdi.store' => 'Subió XML por la API',
        'despacho.declaracion.store' => 'Marcó una declaración como presentada', 'despacho.declaracion.destroy' => 'Regresó una declaración a pendiente',
        'despacho.ptu' => 'Cambió los datos de la PTU',
        'despacho.activos.store' => 'Dio de alta un activo fijo', 'despacho.activos.baja' => 'Dio de baja un activo fijo',
        'despacho.revaluacion.store' => 'Registró la revaluación cambiaria', 'despacho.revaluacion.destroy' => 'Borró la revaluación cambiaria',
        'despacho.centros.store' => 'Guardó un centro de costo', 'despacho.centros.destroy' => 'Quitó un centro de costo',
        'despacho.movimientos.centro' => 'Cambió el centro de costo de un movimiento',
        'despacho.activos.destroy' => 'Borró un activo fijo', 'despacho.activos.polizas' => 'Registró la depreciación',
        'despacho.portal.store' => 'Dio acceso al portal del cliente', 'despacho.portal.destroy' => 'Quitó el acceso al portal del cliente',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function nombreAccion(): string
    {
        return __(self::ACCIONES[$this->accion] ?? $this->accion);
    }
}
