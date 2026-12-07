<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servicio', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('solicitud_id')->unique();
            $table->uuid('cotizacion_id')->unique();
            $table->uuid('perfil_proveedor_id')->index();
            $table->uuid('tecnico_usuario_id')->nullable();
            $table->string('estado')->default('pendiente');
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('solicitud_id')->references('id')->on('solicitud');
            $table->foreign('cotizacion_id')->references('id')->on('cotizacion');
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
            $table->foreign('tecnico_usuario_id')->references('id')->on('usuario');
        });

        Schema::create('historial_servicio', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('servicio_id')->unique();
            $table->uuid('tecnico_usuario_id');
            $table->string('descripcion');
            $table->string('tipo');
            $table->string('detalle_pieza')->nullable();
            $table->timestampTz('fecha');

            $table->foreign('servicio_id')->references('id')->on('servicio');
            $table->foreign('tecnico_usuario_id')->references('id')->on('usuario');
        });

        Schema::create('evidencia', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('solicitud_id')->nullable()->index();
            $table->uuid('historial_servicio_id')->nullable()->index();
            $table->string('url');
            $table->string('public_id')->nullable();
            $table->integer('orden')->default(0);

            $table->foreign('solicitud_id')->references('id')->on('solicitud');
            $table->foreign('historial_servicio_id')->references('id')->on('historial_servicio');
        });

        DB::statement('ALTER TABLE evidencia ADD CONSTRAINT evidencia_un_dueno CHECK ((solicitud_id IS NOT NULL)::int + (historial_servicio_id IS NOT NULL)::int = 1)');

        Schema::create('calificacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('servicio_id')->index();
            $table->string('lado');
            $table->decimal('valor', 2, 1);
            $table->string('comentario')->nullable();
            $table->boolean('es_automatica');

            $table->unique(['servicio_id', 'lado'], 'calificacion_unica_por_lado');
            $table->foreign('servicio_id')->references('id')->on('servicio');
        });

        Schema::create('reclamacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('servicio_id')->index();
            $table->uuid('reclamante_usuario_id')->index();
            $table->string('categoria');
            $table->string('motivo');
            $table->string('estado')->default('abierta');
            $table->timestampTz('creada_en')->useCurrent();
            $table->timestampTz('cerrada_en')->nullable();

            $table->foreign('servicio_id')->references('id')->on('servicio');
            $table->foreign('reclamante_usuario_id')->references('id')->on('usuario');
        });

        Schema::create('sancion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tipo');
            $table->string('codigo');
            $table->string('descripcion');
            $table->uuid('perfil_cliente_id')->nullable()->index();
            $table->uuid('perfil_proveedor_id')->nullable()->index();
            $table->uuid('servicio_id')->nullable()->index();
            $table->uuid('reclamacion_id')->nullable()->index();
            $table->timestampTz('creada_en')->useCurrent();

            $table->foreign('perfil_cliente_id')->references('id')->on('perfil_cliente');
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
            $table->foreign('servicio_id')->references('id')->on('servicio');
            $table->foreign('reclamacion_id')->references('id')->on('reclamacion');
        });

        DB::statement('ALTER TABLE sancion ADD CONSTRAINT sancion_un_perfil CHECK ((perfil_cliente_id IS NOT NULL)::int + (perfil_proveedor_id IS NOT NULL)::int = 1)');

        Schema::create('reporte', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('perfil_cliente_id')->nullable()->index();
            $table->uuid('perfil_proveedor_id')->nullable()->index();
            $table->string('accion');
            $table->string('metrica');
            $table->string('valor');
            $table->timestampTz('fecha');

            $table->foreign('perfil_cliente_id')->references('id')->on('perfil_cliente');
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
        });

        DB::statement('ALTER TABLE reporte ADD CONSTRAINT reporte_un_perfil CHECK ((perfil_cliente_id IS NOT NULL)::int + (perfil_proveedor_id IS NOT NULL)::int = 1)');

        Schema::create('auditoria', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('actor_usuario_id')->nullable()->index();
            $table->string('accion');
            $table->string('entidad');
            $table->uuid('entidad_id')->nullable();
            $table->string('detalle')->nullable();
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('actor_usuario_id')->references('id')->on('usuario');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
        Schema::dropIfExists('reporte');
        Schema::dropIfExists('sancion');
        Schema::dropIfExists('reclamacion');
        Schema::dropIfExists('calificacion');
        Schema::dropIfExists('evidencia');
        Schema::dropIfExists('historial_servicio');
        Schema::dropIfExists('servicio');
    }
};
