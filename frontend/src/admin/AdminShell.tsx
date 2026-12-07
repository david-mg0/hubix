import { useEffect, useMemo, useState, type ComponentType, type ReactNode } from "react";
import {
  ChartColumnIcon,
  ClipboardListIcon,
  CpuIcon,
  HouseIcon,
  LogOutIcon,
  MoonIcon,
  ScrollTextIcon,
  SunIcon,
  Building2Icon,
  ShieldIcon,
  StoreIcon,
  UserRoundIcon,
} from "lucide-react";
import { NavLink, useLocation } from "react-router-dom";
import type { Usuario } from "../api";
import { Logo } from "../Logo";
import { herramientasDe, lugarDe } from "../herramientas";
import { useSesion } from "../sesion";
import { useTema } from "../tema";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupContent,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarInset,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarProvider,
  SidebarTrigger,
} from "@/components/ui/sidebar";
import { TooltipProvider } from "@/components/ui/tooltip";
import { AdminTopbarAcciones, AdminTopbarCentro, AdminTopbarIzq, AdminTopbarProvider } from "./AdminTopbar";
import "./admin-hub.css";

type ItemNav = {
  to: string;
  etiqueta: string;
  icono: ComponentType<{ className?: string }>;
  end?: boolean;
};

const RUTAS_OPERACION = new Set([
  "/inicio",
  "/cliente/trabajos",
  "/proveedor/solicitudes",
  "/proveedor/trabajos",
  "/proveedor/metricas",
]);
const RUTAS_REGISTRO = new Set([
  "/cliente/equipos",
  "/proveedor/equipo",
  "/proveedor/perfil",
]);
const RUTAS_CAMPO = new Set<string>([]);

const OPERACION: ItemNav[] = [
  { to: "/inicio", etiqueta: "Inicio", icono: HouseIcon, end: true },
  { to: "/admin/trabajos", etiqueta: "Trabajos", icono: ClipboardListIcon },
];

const USUARIOS: ItemNav[] = [
  { to: "/admin/usuarios/clientes", etiqueta: "Clientes", icono: UserRoundIcon, end: true },
  { to: "/admin/usuarios/negocios", etiqueta: "Negocios", icono: StoreIcon, end: true },
  { to: "/admin/usuarios/empresas", etiqueta: "Empresas", icono: Building2Icon, end: true },
  { to: "/admin/usuarios/administradores", etiqueta: "Administradores", icono: ShieldIcon, end: true },
];

const RUTAS_LISTADO_USUARIOS = new Set([
  "/admin/usuarios/clientes",
  "/admin/usuarios/negocios",
  "/admin/usuarios/empresas",
  "/admin/usuarios/administradores",
]);

const NEGOCIO: ItemNav[] = [
  { to: "/admin/metricas", etiqueta: "Métricas", icono: ChartColumnIcon },
];

const SISTEMA: ItemNav[] = [
  { to: "/admin/dispositivos", etiqueta: "Dispositivos", icono: CpuIcon },
  { to: "/admin/auditoria", etiqueta: "Auditoría", icono: ScrollTextIcon },
];

function iniciales(nombre: string): string {
  const partes = nombre.trim().split(/\s+/).filter(Boolean);
  const letras = partes.slice(0, 2).map((parte) => parte[0]?.toUpperCase() ?? "");
  return letras.join("") || "N";
}

function activo(pathname: string, to: string, end?: boolean) {
  if (end) return pathname === to;
  return pathname === to || pathname.startsWith(`${to}/`);
}

function subtituloWordmark(usuario: Usuario): string {
  const lugar = lugarDe(usuario);
  if (lugar === "administrador") return "Administración";
  if (lugar === "cliente") return "Cliente";
  if (lugar === "tecnico") return "Campo";
  return "Proveedor";
}

const CLAVE_BARRA = "nexora-barra-lateral";

function leerBarraAbierta(usuarioId: string): boolean {
  try {
    const guardado = localStorage.getItem(`${CLAVE_BARRA}:${usuarioId}`);
    if (guardado === "cerrada") return false;
    if (guardado === "abierta") return true;
  } catch {
    /* sin localStorage */
  }
  return true;
}

function guardarBarraAbierta(usuarioId: string, abierta: boolean) {
  try {
    localStorage.setItem(`${CLAVE_BARRA}:${usuarioId}`, abierta ? "abierta" : "cerrada");
  } catch {
    /* sin localStorage */
  }
}

function tituloBarra(pathname: string): string {
  if (pathname === "/inicio" || pathname.startsWith("/inicio/")) return "Inicio";
  if (pathname.startsWith("/cliente/trabajos")) return "Trabajos";
  if (pathname.startsWith("/cliente/solicitudes/")) return "Solicitud";
  if (pathname.startsWith("/cliente/servicios/")) return "Servicio";
  if (pathname.startsWith("/cliente/historial/")) return "Servicio";
  if (pathname.startsWith("/proveedor/trabajos/solicitudes/")) return "Trabajo";
  if (pathname.startsWith("/proveedor/trabajos/")) return "Trabajo";
  if (pathname.startsWith("/proveedor/servicios/")) return "Trabajo";
  if (pathname.startsWith("/cliente/equipos")) return "Equipos";
  if (pathname.startsWith("/proveedor/solicitudes")) return "Solicitudes";
  if (pathname.startsWith("/proveedor/metricas")) return "Métricas";
  if (pathname.startsWith("/proveedor/trabajos")) return "Trabajos";
  if (pathname.startsWith("/proveedor/servicios")) return "Trabajos";
  if (pathname.startsWith("/proveedor/historial")) return "Trabajos";
  if (pathname.startsWith("/proveedor/equipo")) return "Equipo";
  if (pathname.startsWith("/admin/trabajos/")) return "Expediente";
  if (pathname.startsWith("/admin/trabajos")) return "Trabajos";
  if (pathname.startsWith("/admin/usuarios/clientes")) return "Clientes";
  if (pathname.startsWith("/admin/usuarios/negocios")) return "Negocios";
  if (pathname.startsWith("/admin/usuarios/empresas")) return "Empresas";
  if (pathname.startsWith("/admin/usuarios/administradores")) return "Administradores";
  if (pathname.startsWith("/admin/usuarios/") && !RUTAS_LISTADO_USUARIOS.has(pathname)) return "Ficha";
  if (pathname.startsWith("/admin/usuarios")) return "Usuarios";
  if (pathname.startsWith("/admin/metricas")) return "Métricas";
  if (pathname.startsWith("/admin/ingresos")) return "Métricas";
  if (pathname.startsWith("/admin/reportes")) return "Métricas";
  if (pathname.startsWith("/admin/dispositivos")) return "Dispositivos";
  if (pathname.startsWith("/admin/auditoria")) return "Auditoría";
  return "Inicio";
}

function gruposRol(items: ItemNav[]): { titulo: string; items: ItemNav[] }[] {
  const grupos = [
    { titulo: "Operación", items: items.filter((item) => RUTAS_OPERACION.has(item.to)) },
    { titulo: "Registro", items: items.filter((item) => RUTAS_REGISTRO.has(item.to)) },
    { titulo: "Campo", items: items.filter((item) => RUTAS_CAMPO.has(item.to)) },
  ];
  const cubiertos = new Set(grupos.flatMap((g) => g.items.map((i) => i.to)));
  const resto = items.filter((item) => !cubiertos.has(item.to));
  if (resto.length > 0) grupos.unshift({ titulo: "Menú", items: resto });
  return grupos.filter((grupo) => grupo.items.length > 0);
}

function GrupoNav({ titulo, items, pathname }: { titulo: string; items: ItemNav[]; pathname: string }) {
  return (
    <SidebarGroup>
      <SidebarGroupLabel>{titulo}</SidebarGroupLabel>
      <SidebarGroupContent>
        <SidebarMenu>
          {items.map((item) => {
            const Icono = item.icono;
            return (
              <SidebarMenuItem key={item.to}>
                <SidebarMenuButton
                  asChild
                  isActive={activo(pathname, item.to, item.end)}
                  tooltip={item.etiqueta}
                >
                  <NavLink to={item.to} end={item.end}>
                    <Icono />
                    <span>{item.etiqueta}</span>
                  </NavLink>
                </SidebarMenuButton>
              </SidebarMenuItem>
            );
          })}
        </SidebarMenu>
      </SidebarGroupContent>
    </SidebarGroup>
  );
}

export function AdminShell({
  usuario,
  children,
}: {
  usuario: Usuario;
  children: ReactNode;
}) {
  const { pathname } = useLocation();
  const { salir, cerrarCuenta } = useSesion();
  const { tema, alternar } = useTema();
  const [error, setError] = useState("");
  const [cerrando, setCerrando] = useState(false);
  const [barraAbierta, setBarraAbierta] = useState(() => leerBarraAbierta(usuario.id));
  const aClaro = tema === "oscuro";
  const esAdmin = usuario.tipo_cuenta === "administrador";
  const menuRol = useMemo((): ItemNav[] => {
    if (esAdmin) return [];
    return herramientasDe(usuario).map((h) => ({
      to: h.to,
      etiqueta: h.etiqueta,
      icono: h.icono,
      end: h.to === "/inicio",
    }));
  }, [esAdmin, usuario]);

  useEffect(() => {
    setError("");
  }, [pathname]);

  useEffect(() => {
    setBarraAbierta(leerBarraAbierta(usuario.id));
  }, [usuario.id]);

  function onBarraAbierta(abierta: boolean) {
    setBarraAbierta(abierta);
    guardarBarraAbierta(usuario.id, abierta);
  }

  async function onBaja() {
    if (!window.confirm("La cuenta dejará de poder entrar. ¿Continuar?")) return;
    setError("");
    setCerrando(true);
    try {
      await cerrarCuenta();
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo dar de baja");
      setCerrando(false);
    }
  }

  return (
    <TooltipProvider>
      <AdminTopbarProvider>
      <div className="marco marco-admin">
        <SidebarProvider
          className="h-full min-h-0 overflow-hidden"
          open={barraAbierta}
          onOpenChange={onBarraAbierta}
        >
          <Sidebar collapsible="icon">
            <SidebarHeader>
              <div className="admin-brand">
                <div className="admin-brand-fila">
                  <span className="admin-logo" aria-hidden>
                    <Logo size={30} />
                  </span>
                  <span className="admin-wordmark group-data-[collapsible=icon]:hidden">NEXORA</span>
                </div>
                <span className="admin-wordmark-sub group-data-[collapsible=icon]:hidden">
                  {subtituloWordmark(usuario)}
                </span>
              </div>
            </SidebarHeader>
            <SidebarContent>
              <nav className="flex min-h-0 flex-1 flex-col" aria-label="Navegación principal">
              {esAdmin ? (
                <>
                  <GrupoNav titulo="Operación" items={OPERACION} pathname={pathname} />
                  <GrupoNav titulo="Usuarios" items={USUARIOS} pathname={pathname} />
                  <GrupoNav titulo="Negocio" items={NEGOCIO} pathname={pathname} />
                  <GrupoNav titulo="Sistema" items={SISTEMA} pathname={pathname} />
                </>
              ) : (
                gruposRol(menuRol).map((grupo) => (
                  <GrupoNav key={grupo.titulo} titulo={grupo.titulo} items={grupo.items} pathname={pathname} />
                ))
              )}
              </nav>
            </SidebarContent>
            <SidebarFooter>
              <SidebarMenu>
                <SidebarMenuItem className="admin-sidebar-pie-item">
                  <div className="admin-sidebar-pie">
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                          size="lg"
                          tooltip={usuario.nombre}
                          className="admin-cuenta-sidebar data-[state=open]:bg-sidebar-accent"
                        >
                          <span className="admin-cuenta-marca" aria-hidden>
                            {iniciales(usuario.nombre)}
                          </span>
                          <div className="admin-cuenta-texto group-data-[collapsible=icon]:hidden">
                            <span className="truncate font-medium">{usuario.nombre}</span>
                            <span className="text-muted-foreground truncate text-xs">{usuario.correo}</span>
                          </div>
                        </SidebarMenuButton>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent side="right" align="end" sideOffset={6} className="w-64">
                        <DropdownMenuGroup>
                          <DropdownMenuLabel>
                            <p className="truncate font-medium">{usuario.nombre}</p>
                            <p className="text-muted-foreground truncate text-xs font-normal">{usuario.correo}</p>
                          </DropdownMenuLabel>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                          <DropdownMenuItem onClick={salir}>
                            <LogOutIcon data-icon="inline-start" />
                            Salir
                          </DropdownMenuItem>
                          <DropdownMenuItem variant="destructive" disabled={cerrando} onClick={() => void onBaja()}>
                            {cerrando ? "Cerrando…" : "Dar de baja la cuenta"}
                          </DropdownMenuItem>
                        </DropdownMenuGroup>
                        {error ? <p className="text-destructive px-2 py-1 text-xs">{error}</p> : null}
                      </DropdownMenuContent>
                    </DropdownMenu>
                    <SidebarMenuButton
                      onClick={alternar}
                      tooltip={aClaro ? "Modo claro" : "Modo oscuro"}
                      aria-label={aClaro ? "Modo claro" : "Modo oscuro"}
                      className="admin-tema-sidebar"
                    >
                      {aClaro ? <SunIcon /> : <MoonIcon />}
                    </SidebarMenuButton>
                  </div>
                </SidebarMenuItem>
              </SidebarMenu>
            </SidebarFooter>
          </Sidebar>
          <SidebarInset className="min-h-0 overflow-hidden">
            <header className="admin-topbar">
              <div className="admin-topbar-izq">
                <SidebarTrigger />
                <AdminTopbarIzq lugarPorDefecto={tituloBarra(pathname)} />
              </div>
              <AdminTopbarCentro />
              <AdminTopbarAcciones />
            </header>
            <div className="admin-canvas">{children}</div>
          </SidebarInset>
        </SidebarProvider>
      </div>
      </AdminTopbarProvider>
    </TooltipProvider>
  );
}
