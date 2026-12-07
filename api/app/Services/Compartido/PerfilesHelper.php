<?php

namespace App\Services\Compartido;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\Usuario;

class PerfilesHelper
{
    public static function esProveedor(Usuario $usuario): bool
    {
        return in_array($usuario->tipo_cuenta, [
            TipoCuenta::Proveedor,
            TipoCuenta::Empresa,
            TipoCuenta::Negocio,
        ], true) && $usuario->perfil_proveedor_id !== null;
    }

    public static function esEmpresa(Usuario $usuario): bool
    {
        return in_array($usuario->tipo_cuenta, [
            TipoCuenta::Proveedor,
            TipoCuenta::Empresa,
        ], true) && $usuario->perfil_proveedor_id !== null;
    }

    public static function esLadoAdministrativo(Usuario $usuario): bool
    {
        if (self::esEmpresa($usuario) && $usuario->funcion === FuncionProveedor::Administrativo) {
            return true;
        }
        if ($usuario->tipo_cuenta === TipoCuenta::Negocio && $usuario->funcion === FuncionProveedor::AdministrativoCampo) {
            return true;
        }

        return false;
    }

    public static function esLadoCampo(Usuario $usuario): bool
    {
        return in_array($usuario->funcion, [
            FuncionProveedor::Tecnico,
            FuncionProveedor::AdministrativoCampo,
        ], true);
    }

    public static function puedeMoverServicio(Usuario $usuario): bool
    {
        if (! self::esProveedor($usuario)) {
            return false;
        }
        if ($usuario->tipo_cuenta === TipoCuenta::Negocio) {
            return $usuario->funcion === FuncionProveedor::AdministrativoCampo;
        }

        return in_array($usuario->funcion, [
            FuncionProveedor::Administrativo,
            FuncionProveedor::Tecnico,
        ], true);
    }

    public static function exigirCliente(Usuario $usuario): string
    {
        if ($usuario->tipo_cuenta !== TipoCuenta::Cliente || $usuario->perfil_cliente_id === null) {
            abort(403, 'Solo un cliente puede realizar esta operación');
        }

        return $usuario->perfil_cliente_id;
    }

    public static function exigirProveedor(Usuario $usuario): string
    {
        if (! self::esProveedor($usuario)) {
            abort(403, 'Solo un proveedor puede realizar esta operación');
        }

        return (string) $usuario->perfil_proveedor_id;
    }

    public static function exigirLadoAdministrativo(Usuario $usuario): string
    {
        if (! self::esLadoAdministrativo($usuario)) {
            abort(403, 'Solo el administrativo del perfil puede realizar esta operación');
        }

        return (string) $usuario->perfil_proveedor_id;
    }

    public static function exigirAdministrativoEmpresa(Usuario $usuario): string
    {
        if (! self::esEmpresa($usuario) || $usuario->funcion !== FuncionProveedor::Administrativo) {
            abort(403, 'Solo un administrativo de una empresa puede realizar esta operación');
        }

        return (string) $usuario->perfil_proveedor_id;
    }

    public static function cuentaActiva(Usuario $usuario): bool
    {
        return $usuario->baja_procesada_en === null;
    }
}
