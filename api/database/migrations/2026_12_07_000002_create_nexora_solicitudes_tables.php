<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipo_computo', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('perfil_cliente_id')->index();
            $table->string('nombre');
            $table->string('tipo')->default('otro');
            $table->string('marca')->nullable();
            $table->string('modelo')->nullable();
            $table->string('estado')->default('activo');

            $table->foreign('perfil_cliente_id')->references('id')->on('perfil_cliente');
        });

        Schema::create('solicitud', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('perfil_cliente_id')->index();
            $table->uuid('categoria_id');
            $table->uuid('dirigida_a_perfil_proveedor_id')->nullable();
            $table->string('titulo');
            $table->string('descripcion');
            $table->string('estado')->default('abierta');
            $table->boolean('datos_cerrados')->default(false);
            $table->boolean('clasificacion_pendiente')->default(false);
            $table->string('intencion')->default('arreglar');
            $table->string('sintoma')->nullable();
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('perfil_cliente_id')->references('id')->on('perfil_cliente');
            $table->foreign('categoria_id')->references('id')->on('categoria_servicio');
            $table->foreign('dirigida_a_perfil_proveedor_id')->references('id')->on('perfil_proveedor');
        });

        Schema::create('solicitud_equipo', function (Blueprint $table) {
            $table->uuid('solicitud_id');
            $table->uuid('equipo_id')->index();
            $table->primary(['solicitud_id', 'equipo_id']);

            $table->foreign('solicitud_id')->references('id')->on('solicitud');
            $table->foreign('equipo_id')->references('id')->on('equipo_computo');
        });

        Schema::create('ubicacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('calle_numero');
            $table->string('colonia');
            $table->string('ciudad');
            $table->string('estado');
            $table->string('codigo_postal');
            $table->uuid('perfil_cliente_id')->nullable()->unique();
            $table->uuid('perfil_proveedor_id')->nullable()->unique();
            $table->uuid('solicitud_id')->nullable()->unique();
            $table->decimal('latitud', 9, 6)->nullable();
            $table->decimal('longitud', 10, 6)->nullable();

            $table->foreign('perfil_cliente_id')->references('id')->on('perfil_cliente');
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
            $table->foreign('solicitud_id')->references('id')->on('solicitud');
        });

        DB::statement('ALTER TABLE ubicacion ADD CONSTRAINT ubicacion_un_dueno CHECK ((perfil_cliente_id IS NOT NULL)::int + (perfil_proveedor_id IS NOT NULL)::int + (solicitud_id IS NOT NULL)::int = 1)');
        DB::statement('ALTER TABLE ubicacion ADD CONSTRAINT ubicacion_coords_validas CHECK ((latitud IS NULL AND longitud IS NULL) OR (latitud IS NOT NULL AND longitud IS NOT NULL AND latitud BETWEEN -90 AND 90 AND longitud BETWEEN -180 AND 180))');

        Schema::create('participacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('solicitud_id')->index();
            $table->uuid('perfil_proveedor_id')->index();
            $table->string('estado')->default('pendiente');
            $table->timestampTz('aceptada_en')->nullable();

            $table->unique(['solicitud_id', 'perfil_proveedor_id'], 'participacion_unica');
            $table->foreign('solicitud_id')->references('id')->on('solicitud');
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
        });

        Schema::create('cotizacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('solicitud_id')->index();
            $table->uuid('perfil_proveedor_id')->index();
            $table->uuid('participacion_id')->unique();
            $table->string('descripcion');
            $table->decimal('costo_mxn', 12, 2);
            $table->string('condiciones');
            $table->integer('plazo_inicio_horas')->default(24);
            $table->string('modalidad')->default('en_sitio');
            $table->string('estado')->default('enviada');
            $table->timestampTz('creado_en')->useCurrent();

            $table->unique(['solicitud_id', 'perfil_proveedor_id'], 'cotizacion_unica');
            $table->foreign('solicitud_id')->references('id')->on('solicitud');
            $table->foreign('perfil_proveedor_id')->references('id')->on('perfil_proveedor');
            $table->foreign('participacion_id')->references('id')->on('participacion');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cotizacion');
        Schema::dropIfExists('participacion');
        Schema::dropIfExists('ubicacion');
        Schema::dropIfExists('solicitud_equipo');
        Schema::dropIfExists('solicitud');
        Schema::dropIfExists('equipo_computo');
    }
};
