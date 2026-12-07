<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categoria_servicio', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nombre')->unique();
        });

        Schema::create('perfil_cliente', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tipo');
            $table->string('nombre_comercial')->nullable();
            $table->boolean('bloqueado')->default(false);
            $table->integer('conteo_marcas')->default(0);
            $table->integer('advertencias_ciclo')->default(0);
            $table->timestampTz('creado_en')->useCurrent();
        });

        Schema::create('perfil_proveedor', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tipo');
            $table->string('nombre_comercial');
            $table->string('descripcion');
            $table->boolean('bloqueado')->default(false);
            $table->integer('conteo_marcas')->default(0);
            $table->integer('advertencias_ciclo')->default(0);
            $table->timestampTz('creado_en')->useCurrent();
        });

        Schema::create('perfil_proveedor_categoria', function (Blueprint $table) {
            $table->uuid('perfil_proveedor_id');
            $table->uuid('categoria_id');
            $table->primary(['perfil_proveedor_id', 'categoria_id']);
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
            $table->foreign('categoria_id')->references('id')->on('categoria_servicio');
        });

        Schema::create('perfil_proveedor_intencion', function (Blueprint $table) {
            $table->uuid('perfil_proveedor_id');
            $table->string('intencion');
            $table->primary(['perfil_proveedor_id', 'intencion']);
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
        });

        Schema::create('perfil_proveedor_razon', function (Blueprint $table) {
            $table->uuid('perfil_proveedor_id');
            $table->string('intencion');
            $table->string('razon');
            $table->primary(['perfil_proveedor_id', 'intencion', 'razon']);
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
        });

        Schema::create('usuario', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nombre');
            $table->string('correo')->unique();
            $table->string('contrasena_hash');
            $table->string('telefono');
            $table->string('tipo_cuenta');
            $table->string('funcion')->nullable();
            $table->uuid('perfil_cliente_id')->nullable()->unique();
            $table->uuid('perfil_proveedor_id')->nullable()->index();
            $table->timestampTz('baja_solicitada_en')->nullable();
            $table->timestampTz('baja_procesada_en')->nullable();
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('perfil_cliente_id')->references('id')->on('perfil_cliente');
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
        });

        DB::statement("ALTER TABLE usuario ADD CONSTRAINT usuario_un_perfil CHECK ((tipo_cuenta = 'cliente' AND perfil_cliente_id IS NOT NULL AND perfil_proveedor_id IS NULL AND funcion IS NULL) OR (tipo_cuenta = 'empresa' AND perfil_proveedor_id IS NOT NULL AND perfil_cliente_id IS NULL AND funcion IN ('administrativo', 'tecnico')) OR (tipo_cuenta = 'negocio' AND perfil_proveedor_id IS NOT NULL AND perfil_cliente_id IS NULL AND funcion = 'administrativo_campo') OR (tipo_cuenta = 'administrador' AND perfil_cliente_id IS NULL AND perfil_proveedor_id IS NULL AND funcion IS NULL))");
        DB::statement("CREATE UNIQUE INDEX usuario_negocio_un_usuario ON usuario (perfil_proveedor_id) WHERE (tipo_cuenta = 'negocio')");

        Schema::create('token_recuperacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('usuario_id')->index();
            $table->string('token_hash');
            $table->timestampTz('expira_en');
            $table->boolean('usado')->default(false);

            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        Schema::create('tarifa_tramo', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('costo_desde_mxn', 12, 2)->unique();
            $table->decimal('costo_hasta_mxn', 12, 2)->nullable();
            $table->decimal('porcentaje', 5, 2);
            $table->timestampTz('actualizado_en')->useCurrent();
        });

        DB::statement('ALTER TABLE tarifa_tramo ADD CONSTRAINT tarifa_tramo_desde CHECK (costo_desde_mxn >= 0)');
        DB::statement('ALTER TABLE tarifa_tramo ADD CONSTRAINT tarifa_tramo_rango CHECK (costo_hasta_mxn IS NULL OR costo_hasta_mxn >= costo_desde_mxn)');
        DB::statement('ALTER TABLE tarifa_tramo ADD CONSTRAINT tarifa_tramo_porcentaje CHECK (porcentaje >= 0 AND porcentaje <= 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tarifa_tramo');
        Schema::dropIfExists('token_recuperacion');
        Schema::dropIfExists('usuario');
        Schema::dropIfExists('perfil_proveedor_razon');
        Schema::dropIfExists('perfil_proveedor_intencion');
        Schema::dropIfExists('perfil_proveedor_categoria');
        Schema::dropIfExists('perfil_proveedor');
        Schema::dropIfExists('perfil_cliente');
        Schema::dropIfExists('categoria_servicio');
    }
};
