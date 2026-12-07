import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { Link, useLocation, useNavigate, useParams } from "react-router-dom";
import { ChevronLeftIcon } from "lucide-react";
import {
  abrirReclamacionServicio,
  calificarServicio,
  cancelarServicio,
  CATEGORIAS_RECLAMACION,
  cotizacionesSolicitud,
  elegirCotizacion,
  historialPropio,
  listarSolicitudes,
  obtenerServicio,
  rechazarCotizacion,
  type Cotizacion,
  type EquipoComputo,
  type HistorialItem,
  type ServicioDetalle as ServicioDetalleDatos,
  type Solicitud,
  etiquetaIntencion,
  etiquetaRazon,
  listarUsuariosEmpresa,
  porCotizarProveedor,
} from "../../api";
import { lugarDe } from "../../herramientas";
import { useSesion } from "../../sesion";
import { GaleriaFotos } from "../flujo/FotosCaso";
import { BarraScroll } from "../../components/BarraScroll";
import { useAdminTopbarContexto } from "../../admin/AdminTopbar";
import {
  dineroMxn,
  esPendienteInforme,
  fechaCorta,
  fechaDia,
  tituloEstado,
  tituloEstadoServicio,
  tituloTipoInforme,
} from "../../utilidades/formato";
import { Pastilla } from "../../vista-lista/VistaLista";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { recortar, tonoEstadoServicio } from "../flujo/servicio-ui";
import { tonoEstadoEquipo, tonoEstadoSolicitud } from "./estado-tonos";
import { MapaCaso } from "../MapaCaso";
import { CampoServicioAcciones } from "../flujo/CampoServicioAcciones";
import type { UbicacionSolicitud } from "../../api";
import "./detalle-solicitud-cliente.css";

const PASOS = ["publicada", "cotizaciones", "servicio", "informe", "historial"] as const;
type PasoCaso = (typeof PASOS)[number];

const NOMBRE_PASO: Record<PasoCaso, string> = {
  publicada: "Publicada",
  cotizaciones: "Cotizaciones",
  servicio: "Servicio",
  informe: "Informe",
  historial: "Historial",
};

function EstrellasConfianza({ valor, votos }: { valor: number | null; votos: number }) {
  const nota = valor == null || Number.isNaN(valor) ? null : Math.max(0, Math.min(5, valor));
  const etiqueta =
    nota == null
      ? "Sin calificar"
      : `${nota.toFixed(1)} de 5, ${votos} ${votos === 1 ? "voto" : "votos"}`;
  return (
    <span className="nx-ficha-estrellas" role="img" aria-label={etiqueta}>
      {[0, 1, 2, 3, 4].map((i) => {
        const resto = nota == null ? 0 : nota - i;
        const ancho = resto >= 1 ? 100 : resto <= 0 ? 0 : Math.round(resto * 100);
        return (
          <span key={i} className="nx-estrella" aria-hidden>
            <span className="nx-estrella-vacia">★</span>
            <span className="nx-estrella-llena" style={{ width: `${ancho}%` }}>★</span>
          </span>
        );
      })}
    </span>
  );
}

function hayInforme(servicio: HistorialItem | null): boolean {
  return servicio?.informe != null;
}

function pasoAbierto(cotizaciones: Cotizacion[], servicio: HistorialItem | null): PasoCaso {
  if (servicio) {
    const cerrado = servicio.estado === "cerrado";
    if (hayInforme(servicio) && !cerrado) return "informe";
    if (cerrado || hayInforme(servicio)) return "historial";
    return "servicio";
  }
  if (cotizaciones.length > 0) return "cotizaciones";
  return "publicada";
}

function lineaLugar(solicitud: Solicitud): string {
  return [solicitud.ubicacion?.calle_numero, solicitud.ubicacion?.colonia, solicitud.ubicacion?.ciudad]
    .map((parte) => parte?.trim())
    .filter(Boolean)
    .join(" · ");
}

function lineaCoordenadas(solicitud: Solicitud): string | null {
  const lat = solicitud.ubicacion?.latitud;
  const lng = solicitud.ubicacion?.longitud;
  if (lat == null || lng == null || lat === "" || lng === "") return null;
  return `${lat}, ${lng}`;
}

function nombreCotizacion(c: Cotizacion): string {
  const nombre = c.proveedor?.trim();
  if (nombre) return nombre;
  return recortar(c.descripcion, 28) || "Cotización";
}

function PlanoMini({ etiqueta }: { etiqueta: string }) {
  return (
    <svg viewBox="0 0 160 160" role="img" aria-label={etiqueta}>
      <rect width="160" height="160" fill="var(--superficie-suave, #e4eef6)" />
      <path fill="none" stroke="var(--powder, #4584b6)" strokeWidth="7" d="M0 48h160M0 112h160M42 0v160M108 0v160" />
      <path fill="none" stroke="var(--cerulean, #306998)" strokeWidth="4" d="M0 78h160" />
      <rect x="18" y="18" width="38" height="22" fill="var(--borde, #d7e4ee)" />
      <rect x="54" y="58" width="44" height="16" fill="var(--borde, #d7e4ee)" />
      <rect x="118" y="88" width="28" height="36" fill="var(--borde, #d7e4ee)" />
      <circle cx="80" cy="80" r="9" fill="var(--pollen, #ffd43b)" stroke="var(--onyx, #0a0a0a)" strokeWidth="2" />
    </svg>
  );
}

function ubicacionVacia(): UbicacionSolicitud {
  return {
    id: "",
    calle_numero: "",
    colonia: "",
    ciudad: "",
    estado: "",
    codigo_postal: "",
  };
}

export function DetalleSolicitudCliente() {
  const { solicitudId } = useParams<{ solicitudId: string }>();
  const { pathname } = useLocation();
  const { usuario } = useSesion();
  const esExpedienteProveedor = pathname.startsWith("/proveedor/trabajos/solicitudes/");
  const esVistaCampo = esExpedienteProveedor && usuario != null && lugarDe(usuario) === "tecnico";
  const [solicitud, setSolicitud] = useState<Solicitud | null>(null);
  const [cotizaciones, setCotizaciones] = useState<Cotizacion[]>([]);
  const [servicio, setServicio] = useState<HistorialItem | null>(null);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState("");
  const [ocupado, setOcupado] = useState(false);
  const [abiertaId, setAbiertaId] = useState<string | null>(null);
  const [detalleServicio, setDetalleServicio] = useState<ServicioDetalleDatos | null>(null);
  const [reclamoAbierto, setReclamoAbierto] = useState(false);
  const [calificacionAbierta, setCalificacionAbierta] = useState(false);
  const [cancelarAbierto, setCancelarAbierto] = useState(false);
  const [viendoOtrasCots, setViendoOtrasCots] = useState(false);
  const [tecnicos, setTecnicos] = useState<{ id: string; nombre: string }[]>([]);
  const pasoActualRef = useRef<HTMLLIElement | null>(null);

  const recargar = useCallback(async () => {
    if (!solicitudId) return;
    setError("");
    try {
      if (esExpedienteProveedor) {
        const cots = await cotizacionesSolicitud(solicitudId);
        const hist = await historialPropio();
        const item = hist.find((h) => h.solicitud_id === solicitudId) ?? null;
        if (item) {
          const det = await obtenerServicio(item.servicio_id);
          setServicio(item);
          setDetalleServicio(det);
          setCotizaciones(cots);
          setSolicitud({
            id: solicitudId,
            titulo: det.titulo,
            descripcion: det.descripcion,
            categoria_id: "",
            categoria: det.categoria,
            estado: det.estado_solicitud ?? "asignada",
            datos_cerrados: det.datos_cerrados ?? true,
            creado_en: det.creado_en,
            ubicacion: det.ubicacion ?? ubicacionVacia(),
            equipos: det.equipos,
            fotos: det.fotos_solicitud,
            intencion: det.intencion,
            sintoma: det.sintoma,
          });
          const aceptada = cots.find((c) => c.estado === "aceptada");
          setAbiertaId(aceptada?.id ?? cots[0]?.id ?? null);
        } else {
          const pendientes = await porCotizarProveedor();
          const base = pendientes.find((s) => s.id === solicitudId) ?? null;
          if (!base) {
            setSolicitud(null);
            setServicio(null);
            setDetalleServicio(null);
            setCotizaciones([]);
            return;
          }
          setSolicitud(base);
          setCotizaciones(cots);
          setServicio(null);
          setDetalleServicio(null);
          const enviada = cots.find((c) => c.estado === "enviada");
          setAbiertaId(enviada?.id ?? cots[0]?.id ?? null);
        }
      } else {
        const [solicitudes, cots, hist] = await Promise.all([
          listarSolicitudes(),
          cotizacionesSolicitud(solicitudId),
          historialPropio(),
        ]);
        setSolicitud(solicitudes.find((s) => s.id === solicitudId) ?? null);
        setCotizaciones(cots);
        const item = hist.find((h) => h.solicitud_id === solicitudId) ?? null;
        setServicio(item);
        if (item) {
          try {
            setDetalleServicio(await obtenerServicio(item.servicio_id));
          } catch {
            setDetalleServicio(null);
          }
        } else {
          setDetalleServicio(null);
        }
        setAbiertaId((actual) => {
          if (actual && cots.some((c) => c.id === actual)) return actual;
          const enviada = cots.find((c) => c.estado === "enviada");
          const aceptada = cots.find((c) => c.estado === "aceptada");
          return enviada?.id ?? aceptada?.id ?? cots[0]?.id ?? null;
        });
      }
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo cargar la solicitud");
    } finally {
      setCargando(false);
    }
  }, [solicitudId, esExpedienteProveedor]);

  useEffect(() => {
    void recargar();
  }, [recargar]);

  useEffect(() => {
    if (!esExpedienteProveedor || esVistaCampo || usuario?.tipo_cuenta !== "empresa") return;
    listarUsuariosEmpresa()
      .then((lista) =>
        setTecnicos(
          lista.filter((u) => u.funcion === "tecnico" && !u.baja_procesada).map((u) => ({ id: u.id, nombre: u.nombre })),
        ),
      )
      .catch(() => {
        /* sin lista de técnicos */
      });
  }, [esExpedienteProveedor, esVistaCampo, usuario?.tipo_cuenta]);

  const abierto = pasoAbierto(cotizaciones, servicio);

  const volver = useMemo(
    () => (
      <>
        <Link
          to={esExpedienteProveedor ? "/proveedor/trabajos" : "/cliente/trabajos"}
          className="hub-volver dsc-volver-icon"
          aria-label="Volver a trabajos"
          title="Volver a trabajos"
        >
          <ChevronLeftIcon size={20} strokeWidth={2.2} aria-hidden />
        </Link>
        <nav className="dsc-barra" aria-label="Etapas del caso">
          <ol className="dsc-pasos">
            {PASOS.map((paso) => {
              const actual = abierto === paso;
              return (
                <li
                  key={paso}
                  ref={actual ? pasoActualRef : undefined}
                  aria-current={actual ? "step" : undefined}
                >
                  <span className="dsc-punto" aria-hidden="true" />
                  <span className="dsc-paso-nom" id={`dsc-paso-${paso}`}>
                    {NOMBRE_PASO[paso]}
                  </span>
                </li>
              );
            })}
          </ol>
        </nav>
      </>
    ),
    [abierto, esExpedienteProveedor],
  );
  useAdminTopbarContexto({
    volver,
    titulo: null,
  });

  const cotizacionAbierta = cotizaciones.find((c) => c.id === abiertaId) ?? null;
  const cotizacionElegible = cotizacionAbierta?.estado === "enviada" ? cotizacionAbierta : null;
  const hayEnviada = cotizaciones.some((c) => c.estado === "enviada");

  async function conAccion(accion: () => Promise<unknown>) {
    setOcupado(true);
    setError("");
    try {
      await accion();
      return true;
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo completar la acción");
      return false;
    } finally {
      setOcupado(false);
    }
  }

  async function elegir(c: Cotizacion) {
    await conAccion(async () => {
      await elegirCotizacion(c.id);
      await recargar();
    });
  }

  async function rechazar(c: Cotizacion) {
    await conAccion(async () => {
      await rechazarCotizacion(c.id);
      await recargar();
    });
  }

  useEffect(() => {
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    pasoActualRef.current?.scrollIntoView({
      inline: "nearest",
      block: "nearest",
      behavior: reduce ? "auto" : "smooth",
    });
  }, [abierto]);

  const equiposLista: EquipoComputo[] = solicitud?.equipos ?? [];
  const lugar = solicitud ? lineaLugar(solicitud) : "";
  const coordenadas = solicitud ? lineaCoordenadas(solicitud) : null;
  const calle = solicitud?.ubicacion?.calle_numero?.trim() || lugar || "Sin ubicación registrada";
  const metaLugar = [solicitud?.ubicacion?.colonia, solicitud?.ubicacion?.ciudad, coordenadas]
    .map((parte) => parte?.trim())
    .filter(Boolean)
    .join(" · ");

  function panelLateral(): ReactNode {
    if (!solicitud) return null;
    if (esVistaCampo && detalleServicio) {
      const pendienteInforme = esPendienteInforme(detalleServicio.estado);
      return (
        <>
          <h2 className="dsc-cots-titulo">
            <span>{pendienteInforme ? "Informe" : "En servicio"}</span>
            <span className="dsc-ayuda">
              {pendienteInforme
                ? "Cierra el trabajo con el informe en sitio."
                : "Ejecuta el trabajo asignado."}
            </span>
          </h2>
          <CampoServicioAcciones
            detalle={detalleServicio}
            ocupado={ocupado}
            setOcupado={setOcupado}
            setError={setError}
            onActualizado={recargar}
          />
          {servicio?.informe?.descripcion?.trim() ? (
            <div>
              <p className="dsc-prosa">{servicio.informe.descripcion}</p>
              <p className="dsc-ayuda">
                {tituloTipoInforme(servicio.informe.tipo)}
                {servicio.informe.fecha ? ` · ${fechaCorta(servicio.informe.fecha)}` : ""}
              </p>
            </div>
          ) : null}
        </>
      );
    }
    const n = cotizaciones.length;
    const etapaCotizacion = abierto === "cotizaciones";
    const otrasOcultas = !etapaCotizacion && !viendoOtrasCots;
    const aceptadas = cotizaciones.filter((c) => c.estado === "aceptada");
    const cotizacionesVisibles = otrasOcultas && aceptadas.length > 0 ? aceptadas : cotizaciones;
    const hayOtrasCots = !etapaCotizacion && cotizaciones.some((c) => c.estado !== "aceptada");
    const esperaCliente =
      esExpedienteProveedor && !servicio && solicitud.participacion_estado === "cotizada";
    const porCotizarProveedorVista =
      esExpedienteProveedor && !servicio && solicitud.participacion_estado === "aceptada";
    const tituloLateral = esperaCliente
      ? "En espera del cliente"
      : porCotizarProveedorVista
        ? "Por cotizar"
        : etapaCotizacion
          ? n === 1
            ? "Una cotización"
            : `${n} cotizaciones`
          : abierto === "publicada"
            ? "Cotizaciones"
            : "En servicio";
    const ayuda = esperaCliente
      ? "Tu cotización está enviada. El cliente aún no elige proveedor."
      : porCotizarProveedorVista
        ? "Falta enviar tu cotización dentro del plazo del mercado."
        : hayEnviada
          ? "Compara y elige una para arrancar."
          : servicio
            ? "El proveedor elegido y el avance quedan en este expediente."
            : "Todavía no hay cotizaciones enviadas.";
    const estadoServicio = detalleServicio?.estado.toLowerCase() ?? "";
    const puedeCancelar = estadoServicio === "pendiente" || estadoServicio === "en_curso";
    const ladoCalificacion = esExpedienteProveedor ? "proveedor" : "cliente";
    const yaCalifico =
      detalleServicio?.calificaciones.some((cal) => cal.lado === ladoCalificacion && !cal.es_automatica) ?? false;
    const hayInformeServicio = Boolean(detalleServicio?.informe ?? servicio?.informe);
    const puedeReclamar =
      Boolean(detalleServicio) &&
      !esVistaCampo &&
      estadoServicio !== "cerrado" &&
      estadoServicio !== "cancelado";
    const puedeCalificarProveedor =
      esExpedienteProveedor &&
      !esVistaCampo &&
      hayInformeServicio &&
      !yaCalifico &&
      estadoServicio !== "cancelado";

    function toggleOtrasCots() {
      if (viendoOtrasCots) {
        const aceptada = cotizaciones.find((c) => c.estado === "aceptada");
        if (aceptada) setAbiertaId(aceptada.id);
      }
      setViendoOtrasCots((v) => !v);
    }

    return (
      <>
        <h2 className={n > 0 || abierto !== "publicada" ? "dsc-cots-titulo" : undefined}>
          <span>{tituloLateral}</span>
          {n > 0 ? <span className="dsc-ayuda">{ayuda}</span> : null}
        </h2>
        {n === 0 ? (
          <p className="dsc-cots-vacio dsc-ayuda">Todavía no hay cotizaciones enviadas.</p>
        ) : (
          <div className="dsc-lista-cots">
            {cotizacionesVisibles.map((c) => {
              const abierta = abiertaId === c.id;
              const esAceptada = c.estado === "aceptada";
              const mostrarAccionesServicio =
                esAceptada && detalleServicio && estadoServicio !== "cancelado";
              return (
                <details
                  key={c.id}
                  className="dsc-cot"
                  name="dsc-cotizacion"
                  open={abierta}
                >
                  <summary
                    onClick={(evento) => {
                      evento.preventDefault();
                      setAbiertaId((actual) => (actual === c.id ? null : c.id));
                    }}
                  >
                    <span className="dsc-cot-quien">
                      <strong>{nombreCotizacion(c)}</strong>
                      <EstrellasConfianza
                        valor={c.n_calificaciones_manuales ? Number(c.promedio_manual) : null}
                        votos={c.n_calificaciones_manuales ?? 0}
                      />
                    </span>
                    {esVistaCampo ? null : <span className="dsc-precio">{dineroMxn(c.costo_mxn)}</span>}
                  </summary>
                  <div className="dsc-cot-cuerpo">
                    <p className="dsc-cot-prosa">{c.descripcion}</p>
                    <dl className="dsc-cot-hechos">
                      {c.condiciones ? (
                        <div className="dsc-cot-hecho-ancho">
                          <dt>Alcance</dt>
                          <dd>{c.condiciones}</dd>
                        </div>
                      ) : null}
                      {c.plazo_inicio_horas || c.modalidad ? (
                        <div>
                          <dt>Inicio</dt>
                          <dd>
                            {c.plazo_inicio_horas ?? 24} h · {c.modalidad === "remoto" ? "remoto" : "en sitio"}
                          </dd>
                        </div>
                      ) : null}
                      <div>
                        <dt>Contigo</dt>
                        <dd>
                          {c.servicios_cerrados_con_cliente
                            ? `${c.servicios_cerrados_con_cliente} ${c.servicios_cerrados_con_cliente === 1 ? "servicio cerrado" : "servicios cerrados"}`
                            : "Aún no ha cerrado servicios"}
                        </dd>
                      </div>
                      {c.cobertura_etiquetas && c.cobertura_etiquetas.length > 0 ? (
                        <div>
                          <dt>Atiende</dt>
                          <dd>{c.cobertura_etiquetas.join(" · ")}</dd>
                        </div>
                      ) : null}
                      {esAceptada && servicio ? (
                        <div>
                          <dt>Técnico</dt>
                          <dd>{servicio.tecnico || "Sin asignar"}</dd>
                        </div>
                      ) : null}
                      {c.dirigida ? (
                        <div className="dsc-cot-hecho-ancho">
                          <dt>Dirigida</dt>
                          <dd>Esta solicitud le fue dirigida.</dd>
                        </div>
                      ) : null}
                    </dl>
                    <p className="dsc-cot-fecha">
                      {tituloEstado(c.estado)} · {fechaDia(c.creado_en)}
                    </p>
                    {esAceptada && servicio?.informe?.descripcion?.trim() ? (
                      <section className="dsc-cot-informe" aria-label="Informe">
                        <h3>Informe</h3>
                        <p>{servicio.informe.descripcion}</p>
                        <p className="dsc-ayuda">
                          {tituloTipoInforme(servicio.informe.tipo)}
                          {servicio.informe.fecha ? ` · ${fechaCorta(servicio.informe.fecha)}` : ""}
                        </p>
                      </section>
                    ) : null}
                    {esAceptada &&
                    (mostrarAccionesServicio || hayOtrasCots) ? (
                      <div className="dsc-cot-acciones">
                        {mostrarAccionesServicio && !esExpedienteProveedor && (!yaCalifico || puedeReclamar) ? (
                          <div className="dsc-acciones">
                            {yaCalifico ? null : (
                              <Button
                                type="button"
                                disabled={ocupado}
                                onClick={() => setCalificacionAbierta(true)}
                              >
                                Calificar
                              </Button>
                            )}
                            {puedeReclamar ? (
                              <Button
                                type="button"
                                variant="outline"
                                disabled={ocupado}
                                onClick={() => setReclamoAbierto(true)}
                              >
                                Abrir reclamación
                              </Button>
                            ) : null}
                          </div>
                        ) : null}
                        {mostrarAccionesServicio && !esExpedienteProveedor && puedeCancelar ? (
                          <div className="dsc-acciones">
                            <Button
                              type="button"
                              variant="destructive"
                              disabled={ocupado}
                              onClick={() => setCancelarAbierto(true)}
                            >
                              Cancelar servicio
                            </Button>
                          </div>
                        ) : null}
                        {hayOtrasCots ? (
                          <div className="dsc-acciones">
                            <Button type="button" variant="outline" onClick={toggleOtrasCots}>
                              {viendoOtrasCots ? "Ocultar otras cotizaciones" : "Ver otras cotizaciones"}
                            </Button>
                          </div>
                        ) : null}
                      </div>
                    ) : null}
                  </div>
                </details>
              );
            })}
          </div>
        )}
        {esExpedienteProveedor && !esVistaCampo && detalleServicio ? (
          <>
            <h2 className="dsc-cots-titulo">
              <span>{esPendienteInforme(detalleServicio.estado) ? "Informe" : "Operación"}</span>
              <span className="dsc-ayuda">Asignación, arranque en sitio e informe de campo.</span>
            </h2>
            <CampoServicioAcciones
              detalle={detalleServicio}
              ocupado={ocupado}
              setOcupado={setOcupado}
              setError={setError}
              onActualizado={recargar}
              tecnicos={tecnicos}
            />
            {puedeCalificarProveedor || puedeReclamar ? (
              <div className="dsc-acciones">
                {puedeCalificarProveedor ? (
                  <Button type="button" disabled={ocupado} onClick={() => setCalificacionAbierta(true)}>
                    Calificar servicio
                  </Button>
                ) : null}
                {puedeReclamar ? (
                  <Button type="button" variant="outline" disabled={ocupado} onClick={() => setReclamoAbierto(true)}>
                    Abrir reclamación
                  </Button>
                ) : null}
              </div>
            ) : null}
          </>
        ) : null}
        {etapaCotizacion && cotizacionElegible && !esExpedienteProveedor ? (
          <div className="dsc-acciones">
            <Button
              type="button"
              variant="outline"
              onClick={() => void rechazar(cotizacionElegible)}
              disabled={ocupado}
            >
              Rechazar proveedor
            </Button>
            <Button type="button" onClick={() => void elegir(cotizacionElegible)} disabled={ocupado}>
              Elegir proveedor
            </Button>
          </div>
        ) : null}
        {detalleServicio ? (
          <>
            <DialogCalificacion
              abierto={calificacionAbierta}
              ocupado={ocupado}
              onCerrar={() => setCalificacionAbierta(false)}
              onEnviar={async (datos) => {
                const ok = await conAccion(() => calificarServicio(detalleServicio.id, datos));
                if (ok) setCalificacionAbierta(false);
              }}
            />
            <DialogReclamacion
              abierto={reclamoAbierto}
              ocupado={ocupado}
              onCerrar={() => setReclamoAbierto(false)}
              onEnviar={async (datos) => {
                const ok = await conAccion(() => abrirReclamacionServicio(detalleServicio.id, datos));
                if (ok) setReclamoAbierto(false);
              }}
            />
            <DialogCancelarServicio
              abierto={cancelarAbierto}
              ocupado={ocupado}
              onCerrar={() => setCancelarAbierto(false)}
              onConfirmar={async () => {
                const ok = await conAccion(() => cancelarServicio(detalleServicio.id));
                if (ok) setCancelarAbierto(false);
              }}
            />
          </>
        ) : null}
      </>
    );
  }

  if (!solicitudId) {
    return (
      <section className="hub-page vista-detalle-caso vista-detalle-solicitud">
        <p className="error">Solicitud no válida.</p>
      </section>
    );
  }

  if (cargando || !solicitud) {
    return (
      <section className="hub-page vista-detalle-caso vista-detalle-solicitud" aria-label="Solicitud">
        {error ? <p className="error dsc-error">{error}</p> : null}
        <p className="hub-vacio dsc-vacio-pagina">{cargando ? "Cargando solicitud…" : "No se encontró la solicitud."}</p>
      </section>
    );
  }

  return (
    <section className="hub-page vista-detalle-caso vista-detalle-solicitud" aria-busy={ocupado}>
      <BarraScroll className="dsc-pagina-scroll">
      <article className="dsc-caso" aria-label={solicitud.titulo}>
        {error ? (
          <p className="error dsc-error" role="alert">
            {error}
          </p>
        ) : null}

        <section className="dsc-identidad">
          <div className="dsc-meta">
            <div className="dsc-meta-titulo">
              <h2>{solicitud.titulo}</h2>
              <Pastilla
                tono={
                  servicio
                    ? tonoEstadoServicio(servicio.estado)
                    : esExpedienteProveedor && solicitud.participacion_estado
                      ? tonoEstadoServicio(solicitud.participacion_estado)
                      : tonoEstadoSolicitud(solicitud.estado)
                }
              >
                {servicio
                  ? tituloEstadoServicio(servicio.estado, detalleServicio?.tecnico ?? servicio.tecnico)
                  : esExpedienteProveedor && solicitud.participacion_estado
                    ? tituloEstado(solicitud.participacion_estado)
                    : tituloEstado(solicitud.estado)}
              </Pastilla>
            </div>
            <p className="dsc-ayuda">
              {solicitud.datos_cerrados ? "Datos cerrados" : "Datos abiertos"}
              {solicitud.categoria ? ` · categoría ${solicitud.categoria}` : null}
              {solicitud.clasificacion_pendiente ? " · clasificación pendiente" : null}
              {solicitud.creado_en ? ` · publicada el ${fechaDia(solicitud.creado_en)}` : null}
            </p>
            {solicitud.intencion || solicitud.sintoma ? (
              <p className="dsc-ayuda">
                {solicitud.intencion ? etiquetaIntencion(solicitud.intencion) : null}
                {solicitud.intencion && solicitud.sintoma ? " · " : null}
                {solicitud.sintoma ? etiquetaRazon(solicitud.intencion, solicitud.sintoma) : null}
              </p>
            ) : null}
            <h2 className="dsc-pedido-titulo">Descripción</h2>
            <p className="dsc-prosa">{solicitud.descripcion}</p>
            <GaleriaFotos fotos={solicitud.fotos} etiqueta="Fotos del problema" />
          </div>
          <div className="dsc-divisa" aria-hidden="true" />
          <div className="dsc-foto-zona">
            <figure className="dsc-foto">
              {solicitud.ubicacion?.latitud != null && solicitud.ubicacion?.longitud != null ? (
                <MapaCaso
                  ilustrativo
                  direccion={calle}
                  lat={solicitud.ubicacion.latitud}
                  lng={solicitud.ubicacion.longitud}
                />
              ) : (
                <PlanoMini etiqueta={`Plano de ${calle}`} />
              )}
              <figcaption className="sr-only">Mapa de la ubicación del servicio</figcaption>
            </figure>
            <div>
              <p className="dsc-calle">{calle}</p>
              {metaLugar ? <p className="dsc-ayuda">{metaLugar}</p> : null}
            </div>
          </div>
        </section>

        <section className="dsc-cuerpo">
          <BarraScroll>
            <h2>Equipos vinculados</h2>
            {equiposLista.length === 0 ? (
              <p className="dsc-ayuda">Ninguno vinculado.</p>
            ) : (
              <div className="dsc-lista">
                {equiposLista.map((eq) => (
                  <div key={eq.id} className="dsc-fila-equipo">
                    <span>
                      <strong>{eq.nombre}</strong>
                      <span className="dsc-ayuda">
                        {tituloEstado(eq.estado)}
                        {eq.tipo ? ` · ${eq.tipo}` : ""}
                        {eq.marca ? ` · ${eq.marca}` : ""}
                        {eq.modelo ? ` ${eq.modelo}` : ""}
                      </span>
                    </span>
                    <Pastilla tono={tonoEstadoEquipo(eq.estado)}>Vinculado</Pastilla>
                  </div>
                ))}
              </div>
            )}
          </BarraScroll>
        </section>

        <aside className="dsc-lateral" aria-label="Cotizaciones y avance">
          <BarraScroll>
            <div className="dsc-lateral-cinta">{panelLateral()}</div>
          </BarraScroll>
        </aside>
      </article>
      </BarraScroll>
    </section>
  );
}

/** Técnicos entran al expediente por `solicitud_id`, no por `servicio_id`. */
export function RedirigirServicioACasoProveedor() {
  const { servicioId } = useParams<{ servicioId: string }>();
  const navigate = useNavigate();
  const [error, setError] = useState("");

  useEffect(() => {
    if (!servicioId) return;
    let vivo = true;
    obtenerServicio(servicioId)
      .then((detalle) => {
        if (!vivo) return;
        navigate(`/proveedor/trabajos/solicitudes/${detalle.solicitud_id}`, { replace: true });
      })
      .catch((causa) => {
        if (!vivo) return;
        setError(causa instanceof Error ? causa.message : "No se encontró ese trabajo");
      });
    return () => {
      vivo = false;
    };
  }, [servicioId, navigate]);

  return (
    <section className="hub-page vista-detalle-caso vista-detalle-solicitud">
      <p className={error ? "error dsc-error" : "hub-vacio dsc-vacio-pagina"}>{error || "Cargando caso…"}</p>
    </section>
  );
}

/** Rutas antiguas `/cliente/servicios/:id` y `/cliente/historial/:id` caen en el mismo expediente. */
export function RedirigirServicioACaso() {
  const { servicioId } = useParams<{ servicioId: string }>();
  const navigate = useNavigate();
  const [error, setError] = useState("");

  useEffect(() => {
    if (!servicioId) return;
    let vivo = true;
    obtenerServicio(servicioId)
      .then((detalle) => {
        if (!vivo) return;
        navigate(`/cliente/solicitudes/${detalle.solicitud_id}`, { replace: true });
      })
      .catch((causa) => {
        if (!vivo) return;
        setError(causa instanceof Error ? causa.message : "No se encontró ese servicio");
      });
    return () => {
      vivo = false;
    };
  }, [servicioId, navigate]);

  return (
    <section className="hub-page vista-detalle-caso vista-detalle-solicitud">
      <p className={error ? "error dsc-error" : "hub-vacio dsc-vacio-pagina"}>{error || "Cargando caso…"}</p>
    </section>
  );
}

function DialogCancelarServicio({
  abierto,
  ocupado,
  onCerrar,
  onConfirmar,
}: {
  abierto: boolean;
  ocupado: boolean;
  onCerrar: () => void;
  onConfirmar: () => Promise<void>;
}) {
  return (
    <Dialog open={abierto} onOpenChange={(siguiente) => (!ocupado && !siguiente ? onCerrar() : undefined)}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>¿Cancelar este servicio?</DialogTitle>
          <DialogDescription>
            El proveedor recibe aviso. La cotización aceptada se conserva. Esto no abre una reclamación y no se puede deshacer.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button type="button" variant="ghost" disabled={ocupado} onClick={onCerrar}>
            Volver
          </Button>
          <Button type="button" variant="destructive" disabled={ocupado} onClick={() => void onConfirmar()}>
            {ocupado ? "Cancelando…" : "Sí, cancelar servicio"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function DialogCalificacion({
  abierto,
  ocupado,
  onCerrar,
  onEnviar,
}: {
  abierto: boolean;
  ocupado: boolean;
  onCerrar: () => void;
  onEnviar: (datos: { valor: number; comentario?: string }) => Promise<void>;
}) {
  function onSubmit(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const fd = new FormData(evento.currentTarget);
    void onEnviar({
      valor: Number(fd.get("valor")),
      comentario: String(fd.get("comentario") ?? "").trim() || undefined,
    });
  }

  return (
    <Dialog open={abierto} onOpenChange={(siguiente) => (!ocupado && !siguiente ? onCerrar() : undefined)}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Calificar servicio</DialogTitle>
          <DialogDescription>De 1 a 5, con el informe a la vista. El 4.5 automático no cuenta como reputación.</DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit}>
          <FieldGroup>
            <Field>
              <FieldLabel htmlFor="dsc-cal-valor">Valor</FieldLabel>
              <Input id="dsc-cal-valor" name="valor" type="number" min={1} max={5} step={0.5} defaultValue={5} required />
            </Field>
            <Field>
              <FieldLabel htmlFor="dsc-cal-comentario">Comentario (opcional)</FieldLabel>
              <Textarea id="dsc-cal-comentario" name="comentario" rows={2} />
            </Field>
          </FieldGroup>
          <DialogFooter className="mt-4">
            <Button type="button" variant="ghost" disabled={ocupado} onClick={onCerrar}>
              Cerrar
            </Button>
            <Button type="submit" disabled={ocupado}>
              {ocupado ? "Enviando…" : "Enviar calificación"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function DialogReclamacion({
  abierto,
  ocupado,
  onCerrar,
  onEnviar,
}: {
  abierto: boolean;
  ocupado: boolean;
  onCerrar: () => void;
  onEnviar: (datos: { categoria: string; motivo: string }) => Promise<void>;
}) {
  function onSubmit(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const fd = new FormData(evento.currentTarget);
    void onEnviar({
      categoria: String(fd.get("categoria") ?? ""),
      motivo: String(fd.get("motivo") ?? "").trim(),
    });
  }

  return (
    <Dialog open={abierto} onOpenChange={(siguiente) => (!ocupado && !siguiente ? onCerrar() : undefined)}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Abrir reclamación</DialogTitle>
          <DialogDescription>No cancela el servicio. El administrador atiende el trámite.</DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit}>
          <FieldGroup>
            <Field>
              <FieldLabel htmlFor="dsc-rec-categoria">Categoría</FieldLabel>
              <select
                id="dsc-rec-categoria"
                name="categoria"
                className="nx-select-nativo"
                defaultValue={CATEGORIAS_RECLAMACION[0]?.valor}
              >
                {CATEGORIAS_RECLAMACION.map((c) => (
                  <option key={c.valor} value={c.valor}>
                    {c.etiqueta}
                  </option>
                ))}
              </select>
            </Field>
            <Field>
              <FieldLabel htmlFor="dsc-rec-motivo">Motivo</FieldLabel>
              <Textarea id="dsc-rec-motivo" name="motivo" rows={3} required />
            </Field>
          </FieldGroup>
          <DialogFooter className="mt-4">
            <Button type="button" variant="ghost" disabled={ocupado} onClick={onCerrar}>
              Cerrar
            </Button>
            <Button type="submit" disabled={ocupado}>
              {ocupado ? "Abriendo…" : "Abrir reclamación"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
