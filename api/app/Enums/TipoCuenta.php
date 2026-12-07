<?php

namespace App\Enums;

enum TipoCuenta: string
{
    case Cliente = 'cliente';
    case Proveedor = 'proveedor';
    case Empresa = 'empresa';
    case Negocio = 'negocio';
    case Administrador = 'administrador';
}
