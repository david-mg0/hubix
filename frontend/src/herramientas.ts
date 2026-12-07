import type { IconType } from "react-icons";
import {
  LuChartColumn,
  LuClipboardList,
  LuCpu,
  LuHouse,
  LuMonitor,
  LuScrollText,
  LuUsers,
  LuWrench,
} from "react-icons/lu";
import type { Usuario } from "./api";

export type Lugar = "cliente" | "administrativo" | "tecnico" | "administrador";

export type Seccion = {
  titulo: string;
  texto: string;
};

export type Herramienta = {
  to: string;
  etiqueta: string;
  icono: IconType;
  resumen: string;
  texto: string;
  lugares: Lugar[];
  accion?: string;
  secciones: Seccion[];
  /** La ruta ya tiene pantalla propia. La barra solo enlaza. */
  existente?: boolean;
};

export function lugarDe(usuario: Usuario): Lugar {
  if (usuario.tipo_cuenta === "cliente") return "cliente";
  if (usuario.tipo_cuenta === "administrador") return "administrador";
  if (usuario.funcion === "tecnico" || usuario.funcion === "administrativo_campo") return "tecnico";
  return "administrativo";
}

const cliente: Herramienta[] = [
  {
    to: "/cliente/trabajos",
    etiqueta: "Trabajos",
    icono: LuClipboardList,
    resumen: "Solicitudes, servicios en curso e historial.",
    texto: "Una sola lista del caso: la solicitud mientras esperas cotización, el servicio mientras está en curso y el historial cuando ya cerró o se canceló.",
    lugares: ["cliente"],
    accion: "Publicar solicitud",
    secciones: [],
    existente: true,
  },
  {
    to: "/cliente/equipos",
    etiqueta: "Equipos",
    icono: LuMonitor,
    resumen: "Equipos de cómputo de tu perfil.",
    texto: "Equipos de cómputo de tu perfil, con tipo y expediente de servicios cerrados. Al publicar una solicitud se marcan los que entran.",
    lugares: ["cliente"],
    accion: "Agregar equipo",
    secciones: [],
    existente: true,
  },
];

const proveedor: Herramienta[] = [
  {
    to: "/proveedor/solicitudes",
    etiqueta: "Solicitudes",
    icono: LuClipboardList,
    resumen: "Aceptar, denegar o cotizar.",
    texto: "Solicitudes abiertas que tu perfil puede atender. Aceptar abre 24 horas para cotizar y no reserva la solicitud. Denegar la oculta para tu perfil. La cotización es una por solicitud y no se modifica.",
    lugares: ["administrativo"],
    secciones: [],
    existente: true,
  },
  {
    to: "/proveedor/trabajos",
    etiqueta: "Trabajos",
    icono: LuWrench,
    resumen: "Del pendiente al historial.",
    texto: "Trabajos asignados a tu perfil: cotizar, en curso y, al final, el historial de lo ya cerrado. El administrativo asigna técnico; en campo ejecutas el servicio.",
    lugares: ["administrativo", "tecnico"],
    secciones: [],
    existente: true,
  },
  {
    to: "/proveedor/metricas",
    etiqueta: "Métricas",
    icono: LuChartColumn,
    resumen: "Números de tu perfil.",
    texto: "Solicitudes, cotizaciones, trabajos, calificaciones y cobertura frente a la demanda que ves en mercado. Solo el administrativo del perfil.",
    lugares: ["administrativo"],
    secciones: [],
    existente: true,
  },
  {
    to: "/proveedor/equipo",
    etiqueta: "Equipo",
    icono: LuUsers,
    resumen: "Usuarios del perfil.",
    texto: "Usuarios administrativos y técnicos de tu perfil.",
    lugares: ["administrativo"],
    accion: "Agregar usuario",
    secciones: [],
    existente: true,
  },
  {
    to: "/proveedor/perfil",
    etiqueta: "Perfil",
    icono: LuClipboardList,
    resumen: "Cobertura de trabajo.",
    texto: "Tipos de trabajo, síntomas y encargos que atiendes. Afecta avisos y el filtro «Las mismas que mi perfil» en el mercado.",
    lugares: ["administrativo", "tecnico"],
    secciones: [],
    existente: true,
  },
];

const administrador: Herramienta[] = [
  {
    to: "/admin/usuarios",
    etiqueta: "Usuarios",
    icono: LuUsers,
    resumen: "Padrón, altas, edición y marcas del perfil.",
    texto: "Padrón de perfiles y cuentas: altas, edición, marcas y bloqueo del perfil.",
    lugares: ["administrador"],
    secciones: [],
    existente: true,
  },
  {
    to: "/admin/trabajos",
    etiqueta: "Trabajos",
    icono: LuClipboardList,
    resumen: "Solicitudes, cotizaciones, servicios y reclamaciones por caso.",
    texto: "Cada fila es un caso: la solicitud, sus cotizaciones, el servicio si hubo aceptación, calificaciones, reclamación y marcas de ese caso. Cancelar un servicio no es lo mismo que reclamar.",
    lugares: ["administrador"],
    secciones: [
      { titulo: "Expediente", texto: "Solicitud, cotizaciones, servicio, calificaciones y reclamación ligados al mismo caso." },
      { titulo: "Marcas del caso", texto: "Advertencias o sanciones sobre el caso (RN-011), distintas del padrón de marcas del perfil." },
    ],
    existente: true,
  },
  {
    to: "/admin/metricas",
    etiqueta: "Métricas",
    icono: LuChartColumn,
    resumen: "Números de plataforma y negocio.",
    texto: "Comisión, demanda por tipo de trabajo y lo que publican, cotizan o cierran los perfiles. Sirve para decidir. No es el historial de un caso.",
    lugares: ["administrador"],
    secciones: [],
    existente: true,
  },
  {
    to: "/admin/dispositivos",
    etiqueta: "Dispositivos",
    icono: LuCpu,
    resumen: "Dispositivos de campo autorizados.",
    texto: "Dispositivos ESP32 autorizados para la captura en campo. Qué más entra además de la voz sigue abierto.",
    lugares: ["administrador"],
    secciones: [],
    existente: true,
  },
  {
    to: "/admin/auditoria",
    etiqueta: "Auditoría",
    icono: LuScrollText,
    resumen: "Log de acciones administrativas.",
    texto: "Registro de altas, ediciones, marcas, desbloqueo, baja procesada, tramos, dispositivos y consultas de historial acotadas. No es historial de servicios, reporte ni SIEM.",
    lugares: ["administrador"],
    secciones: [],
    existente: true,
  },
];

const inicio: Herramienta = {
  to: "/inicio",
  etiqueta: "Inicio",
  icono: LuHouse,
  resumen: "Tu cuenta.",
  texto: "",
  lugares: ["cliente", "administrativo", "tecnico", "administrador"],
  secciones: [],
  existente: true,
};

export const herramientas: Herramienta[] = [inicio, ...cliente, ...proveedor, ...administrador];

export function herramientasDe(usuario: Usuario): Herramienta[] {
  const lugar = lugarDe(usuario);
  return herramientas.filter((herramienta) => herramienta.lugares.includes(lugar));
}
