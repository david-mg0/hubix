const ACCIONES: Record<string, string> = {
  alta_cuenta: "Alta de cuenta",
  edicion_cuenta: "Edición de cuenta",
  baja_procesada: "Baja de perfil",
  marca: "Registro de marca",
  desbloqueo: "Desbloqueo de perfil",
  consulta_historial: "Consulta de historial",
  operacion_dispositivo: "Operación de dispositivo",
  conversion_solicitada: "Conversión pedida",
  conversion_autorizada: "Conversión autorizada",
  conversion_rechazada: "Conversión rechazada",
  edicion_tarifas: "Edición de tarifas",
};

const ENTIDADES: Record<string, string> = {
  usuario: "Usuario",
  sancion: "Marca",
  solicitud: "Solicitud",
  dispositivo_esp32: "Dispositivo",
  perfil_cliente: "Cliente",
  perfil_proveedor: "Proveedor",
  tarifa_tramo: "Tramo de tarifa",
  tarifa_alquiler: "Alquiler",
};

const TIPOS: Record<string, string> = {
  cliente: "Cliente",
  empresa: "Empresa",
  negocio: "Negocio",
  administrador: "Administrador",
  proveedor: "Proveedor",
  admin: "Administrador",
};

const FUNCIONES: Record<string, string> = {
  administrativo: "Administrativo",
  tecnico: "Técnico",
  administrativo_campo: "Administrativo de campo",
};

const MARCAS: Record<string, string> = {
  reiteracion_vencimiento_24h: "Reiteración de vencimientos sin cotizar",
  servicio_sin_iniciar: "Servicio asignado sin iniciar",
  informe_no_completado: "Informe de servicio no completado",
  cancelacion_reiterada_servicio: "Cancelación reiterada de servicio",
  uso_indebido_reclamacion: "Uso indebido de reclamación",
  alcance_distinto_solicitud: "El trabajo pedido no corresponde a la solicitud",
};

const TIPOS_MARCA: Record<string, string> = {
  advertencia: "Advertencia",
  sancion: "Sanción",
};

export function etiquetaAccion(accion: string): string {
  return legible(accion, ACCIONES);
}

export function etiquetaEntidad(entidad: string): string {
  return legible(entidad, ENTIDADES);
}

export function etiquetaTipo(tipo: string | null): string | null {
  if (!tipo) return null;
  return legible(tipo, TIPOS);
}

export function etiquetaFuncion(funcion: string | null): string | null {
  if (!funcion) return null;
  return legible(funcion, FUNCIONES);
}

export function nombreVisible(nombre: string | null, entidad: string): string {
  if (!nombre) return etiquetaEntidad(entidad);
  if (!nombre.includes("_")) return nombre;
  return nombre
    .split(" · ")
    .map((parte) => frase(parte.trim()))
    .join(" · ");
}

export function detalleLegible(detalle: string | null, accion: string): string | null {
  const texto = detalle?.trim();
  if (!texto) return null;

  const alta = texto.match(/^alta\s+(cliente|empresa|negocio|administrador|proveedor|admin)\s+(\S+)$/i);
  if (alta) {
    const tipo = (TIPOS[alta[1].toLowerCase()] ?? frase(alta[1])).toLowerCase();
    return `Cuenta de ${tipo} para ${alta[2]}`;
  }
  if (/^alta admin$/i.test(texto)) return "Cuenta de administrador";

  const altaDispositivo = texto.match(/^alta\s+(\S+)$/i);
  if (altaDispositivo && accion === "operacion_dispositivo") {
    return `Dispositivo ${altaDispositivo[1]} dado de alta`;
  }

  if (texto === "baja procesada" || texto === "baja de perfil procesada") {
    return "La baja del perfil quedó procesada";
  }
  if (texto === "desbloqueo de perfil") return "El perfil quedó desbloqueado";
  if (texto === "asignar") return "El dispositivo quedó asignado";
  if (texto === "desasignar al pool") return "El dispositivo volvió al pool";

  const edicion = texto.match(/^edici[oó]n\s+(\S+)$/i);
  if (edicion) return `Correo actualizado a ${edicion[1]}`;

  const marca = texto.match(/^(advertencia|sancion):([a-z0-9_]+)$/i);
  if (marca) {
    const tipo = TIPOS_MARCA[marca[1].toLowerCase()] ?? "Marca";
    return `${tipo}: ${MARCAS[marca[2]] ?? frase(marca[2])}`;
  }

  const porcentaje = texto.match(/^porcentaje=(\S+)$/);
  if (porcentaje) return `Comisión del tramo actualizada al ${limpiarNumero(porcentaje[1])}%`;
  const alquiler = texto.match(/^porcentaje_n=(\S+)$/);
  if (alquiler) return `Porcentaje de alquiler actualizado al ${limpiarNumero(alquiler[1])}%`;

  if (texto.startsWith("hacia=")) {
    const destino = texto.includes("hacia=negocio") ? "negocio" : "empresa";
    const extras = texto.match(/extras=([^;]*)/)?.[1]?.split(",").map((id) => id.trim()).filter(Boolean) ?? [];
    const base = `Pide pasar el perfil a ${destino}`;
    if (extras.length === 0) return base;
    return extras.length === 1 ? `${base}. Hay 1 cuenta extra` : `${base}. Hay ${extras.length} cuentas extra`;
  }

  if (texto === "historial acotado de ambos perfiles del caso") {
    return "Consulta del historial de ambos perfiles del caso";
  }
  if (/^proveedor\s+\S+$/i.test(texto)) return "Consulta del historial del proveedor";

  return fraseSuelta(texto);
}

export function actorVisible(nombre: string | null): string {
  return nombre?.trim() || "Registro automático";
}

function legible(clave: string, mapa: Record<string, string>): string {
  if (mapa[clave]) return mapa[clave];
  return frase(clave);
}

function frase(clave: string): string {
  const texto = clave.replaceAll("_", " ").trim();
  if (!texto) return clave;
  return texto.charAt(0).toUpperCase() + texto.slice(1);
}

function fraseSuelta(texto: string): string {
  if (/[A-ZÁÉÍÓÚÑ]/.test(texto) && !texto.includes("_") && !texto.includes("=")) return texto;
  return frase(texto.replaceAll("=", " "));
}

function limpiarNumero(valor: string): string {
  if (!valor.includes(".")) return valor;
  return valor.replace(/0+$/, "").replace(/\.$/, "");
}
