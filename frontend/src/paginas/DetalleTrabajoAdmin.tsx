import { Fragment, useEffect, useMemo, useState, type CSSProperties, type ReactNode } from "react";
import { Link, useParams } from "react-router-dom";
import { ChevronLeftIcon, ChevronRightIcon, FlagIcon, MapPinIcon, UserRoundIcon } from "lucide-react";
import { LuTriangleAlert } from "react-icons/lu";
import { cn } from "cn";
import { useAdminTopbarContexto } from "../admin/AdminTopbar";
import {
  listarUsuariosAdmin,
  obtenerTrabajoAdmin,
  type CotizacionTrabajo,
  type ExpedienteTrabajo,
  type UsuarioLista,
  etiquetaIntencion,
  etiquetaRazon,
} from "../api";
import { dineroMxn, esPendienteInforme, tituloEstado, tituloTipoInforme } from "../utilidades/formato";
import {
  FormCerrarReclamacion,
  FormMarcaCaso,
  type FeedbackMarcaCasoModal,
} from "../trabajos-expediente-formularios";
import { BarraScroll } from "../components/BarraScroll";
<<<<<<< HEAD
import { MapaCaso } from "./MapaCaso";
=======
import { Pastilla, type TonoPastilla } from "../vista-lista/VistaLista";
import { tonoEstadoServicio } from "./flujo/servicio-ui";
import { MapaCaso } from "./MapaCaso";
import { Badge } from "@/components/ui/badge";
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
import { Button } from "@/components/ui/button";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { hueDeId, iniciales } from "./usuarios-tabla";
import "../detalle-trabajo-admin.css";
import "../usuarios-v2.css";
import "../usuarios-admin.css";
import "../trabajos-admin.css";

type PestaniaCaso = "cotizacion" | "servicio";
type PestaniaMarcasModal = "ver" | "registrar";

const fechaCorta = new Intl.DateTimeFormat("es-MX", {
  day: "2-digit",
  month: "short",
  year: "numeric",
});
const fechaHora = new Intl.DateTimeFormat("es-MX", {
  day: "2-digit",
  month: "short",
  year: "numeric",
  hour: "2-digit",
  minute: "2-digit",
});

function etiquetaEstado(valor: string): string {
  return tituloEstado(valor);
}

function formatearFecha(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "—";
  return fechaCorta.format(d);
}

function formatearFechaHora(iso: string | null | undefined): string {
  if (!iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "—";
  return fechaHora.format(d);
}

function inferirEtapa(exp: ExpedienteTrabajo): string {
  if (exp.servicio) return "Servicio";
  if (exp.cotizaciones.length > 0) return "Cotización";
  return "Solicitud";
}

function pestaniaDeEtapa(exp: ExpedienteTrabajo): PestaniaCaso {
  if (exp.servicio) return "servicio";
  return "cotizacion";
}

function textoReclamacion(exp: ExpedienteTrabajo): string {
  if (exp.reclamaciones.some((r) => r.estado === "abierta")) return "Abierta";
  if (exp.reclamaciones.some((r) => r.estado === "cerrada")) return "Cerrada";
  return "—";
}

function lineasUbicacion(u: ExpedienteTrabajo["solicitud"]["ubicacion"]): string[] {
  if (!u) return [];
  const ciudadEstado = [u.ciudad, u.estado].filter(Boolean).join(", ");
  const pie = ciudadEstado
    ? u.codigo_postal
      ? `${ciudadEstado} · ${u.codigo_postal}`
      : ciudadEstado
    : u.codigo_postal;
  return [u.calle_numero, u.colonia, pie].filter(Boolean);
}

function cotizacionesOrdenadas(lista: CotizacionTrabajo[]): CotizacionTrabajo[] {
  return [...lista].sort((a, b) => {
    if (a.estado === "aceptada" && b.estado !== "aceptada") return -1;
    if (b.estado === "aceptada" && a.estado !== "aceptada") return 1;
    return (b.creado_en ?? "").localeCompare(a.creado_en ?? "");
  });
}

function cuentaIdDePerfil(
  cuentas: UsuarioLista[],
  perfilId: string,
  lado: "cliente" | "proveedor",
): string | null {
  const candidatos = cuentas.filter((cuenta) =>
    lado === "cliente" ? cuenta.perfil_cliente_id === perfilId : cuenta.perfil_proveedor_id === perfilId,
  );
  if (candidatos.length === 0) return null;
  if (lado === "proveedor") {
    const principal = candidatos.find(
      (cuenta) => cuenta.funcion === "administrativo" || cuenta.funcion === "administrativo_campo",
    );
    return (principal ?? candidatos[0]).id;
  }
  return candidatos[0].id;
}

function textoAlcance(expediente: ExpedienteTrabajo): string {
  const dirigidoId = expediente.solicitud.dirigida_a_perfil_proveedor_id;
  if (!dirigidoId) return "Abierta al mercado";
  const nombre =
    expediente.participaciones.find((p) => p.perfil_proveedor_id === dirigidoId)?.proveedor ??
    expediente.cotizaciones.find((c) => c.perfil_proveedor_id === dirigidoId)?.proveedor ??
    null;
  return nombre ? `Dirigida a ${nombre}` : "Dirigida a un proveedor concreto";
}

export function DetalleTrabajoAdmin() {
  const { solicitudId } = useParams<{ solicitudId: string }>();
  const [expediente, setExpediente] = useState<ExpedienteTrabajo | null>(null);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    if (!solicitudId) return;
    let activo = true;
    setCargando(true);
    setError("");
    obtenerTrabajoAdmin(solicitudId)
      .then((exp) => {
        if (activo) setExpediente(exp);
      })
      .catch((causa) => {
        if (activo) {
          setError(causa instanceof Error ? causa.message : "No se pudo cargar el caso");
          setExpediente(null);
        }
      })
      .finally(() => {
        if (activo) setCargando(false);
      });
    return () => {
      activo = false;
    };
  }, [solicitudId]);

  const titulo = expediente?.solicitud.titulo ?? (cargando ? "Cargando…" : "Caso");
  const etapa = expediente ? inferirEtapa(expediente) : null;
  const volver = useMemo(
    () => (
      <>
        <Link to="/admin/trabajos" className="hub-volver">
          ← Trabajos
        </Link>
        {etapa ? <Badge variant="secondary">{etapa}</Badge> : null}
      </>
    ),
    [etapa],
  );
  useAdminTopbarContexto({ volver });

  if (!solicitudId) {
    return (
      <section className="hub-page vista-usuarios-v2 vista-usuario-detalle vista-detalle-caso">
        <p className="error-crm">Identificador de caso no válido.</p>
      </section>
    );
  }

  const reclamacionAbierta = expediente?.reclamaciones.find((r) => r.estado === "abierta") ?? null;
  const servicio = expediente?.servicio ?? null;

  return (
    <section className="hub-page vista-usuarios-v2 vista-usuario-detalle vista-detalle-caso" aria-label={titulo}>
      {error ? <p className="error-crm">{error}</p> : null}

      {servicio && esPendienteInforme(servicio.estado) ? (
        <div className="aviso-detalle" role="status">
          <LuTriangleAlert aria-hidden />
          <div>
            <strong>Servicio pendiente de informe</strong>
            <span>El proveedor debe registrar el informe para cerrar el servicio.</span>
          </div>
        </div>
      ) : null}

      {cargando && !expediente ? (
        <p className="vacio">Cargando expediente…</p>
      ) : !expediente ? (
        <p className="vacio">Sin datos del caso.</p>
      ) : (
        <FichaCaso
          key={expediente.solicitud.id}
          expediente={expediente}
          reclamacionAbierta={reclamacionAbierta}
          onActualizado={setExpediente}
        />
      )}
    </section>
  );
}

function FichaCaso({
  expediente,
  reclamacionAbierta,
  onActualizado,
}: {
  expediente: ExpedienteTrabajo;
  reclamacionAbierta: ExpedienteTrabajo["reclamaciones"][number] | null;
  onActualizado: (siguiente: ExpedienteTrabajo) => void;
}) {
  const [pestania, setPestania] = useState<PestaniaCaso>(() => pestaniaDeEtapa(expediente));
  const { solicitud } = expediente;
  const nCotizaciones = expediente.cotizaciones.length;
  const etapa = inferirEtapa(expediente);
  const reclTexto = textoReclamacion(expediente);
  const ubicacion = lineasUbicacion(solicitud.ubicacion);
  const direccionMapa = ubicacion.length > 0 ? ubicacion.join(", ") : "Sin ubicación registrada";
  const [marcaAbierta, setMarcaAbierta] = useState(false);
  const [mapaAbierto, setMapaAbierto] = useState(false);
  const [cuentas, setCuentas] = useState<UsuarioLista[]>([]);

  useEffect(() => {
    let activo = true;
    listarUsuariosAdmin()
      .then((lista) => {
        if (activo) setCuentas(lista);
      })
      .catch(() => {
        if (activo) setCuentas([]);
      });
    return () => {
      activo = false;
    };
  }, []);

  const cuentaClienteId = useMemo(
    () => cuentaIdDePerfil(cuentas, solicitud.perfil_cliente_id, "cliente"),
    [cuentas, solicitud.perfil_cliente_id],
  );

  return (
    <div className="ficha-crm ficha-crm-sin-der">
      <aside className="ficha-crm-izq" aria-label="Datos del caso">
        <BarraScroll>
        <header className="ficha-crm-identidad">
          <div className="ficha-crm-identidad-fila">
            <AvatarCaso
              nombre={solicitud.cliente}
              semilla={solicitud.perfil_cliente_id}
              className="ficha-crm-avatar"
            />
            <div className="ficha-crm-identidad-nombre-fila">
              <p className="ficha-crm-identidad-nombre">{solicitud.cliente}</p>
              <EnlaceFichaPerfil cuentaId={cuentaClienteId} etiqueta={solicitud.cliente} />
            </div>
          </div>
          <h2>{solicitud.titulo}</h2>
          <p className="ficha-crm-identidad-sub">
            {solicitud.categoria} · {etapa}
            {solicitud.intencion ? ` · ${etiquetaIntencion(solicitud.intencion)}` : ""}
            {solicitud.sintoma ? ` · ${etiquetaRazon(solicitud.intencion, solicitud.sintoma)}` : ""}
            {solicitud.clasificacion_pendiente ? " · clasificación pendiente" : ""}
          </p>
        </header>

        <SeccionColapsable titulo="Sobre este caso" abierta>
          <p className="ficha-caso-descripcion">{solicitud.descripcion}</p>
        </SeccionColapsable>

        <SeccionColapsable
          titulo="Ubicación"
          abierta
          extra={
            ubicacion.length > 0 ? (
              <Tooltip>
                <TooltipTrigger asChild>
                  <Button
                    type="button"
                    variant="outline"
                    size="icon-sm"
                    className="btn-ficha-perfil ficha-caso-btn-mapa"
                    aria-label="Ver mapa"
                    onClick={(event) => {
                      event.stopPropagation();
                      setMapaAbierto(true);
                    }}
                  >
                    <MapPinIcon className="size-4" aria-hidden />
                  </Button>
                </TooltipTrigger>
                <TooltipContent side="bottom">Ver mapa</TooltipContent>
              </Tooltip>
            ) : null
          }
        >
          {ubicacion.length > 0 ? (
            <>
              <p className="ficha-caso-direccion">
                {ubicacion.map((linea) => (
                  <span key={linea}>{linea}</span>
                ))}
              </p>
              <Button
                type="button"
                variant="outline"
                size="sm"
                className="ficha-caso-btn-mapa"
                onClick={() => setMapaAbierto(true)}
              >
                Ver mapa
              </Button>
            </>
          ) : (
            <p className="ficha-crm-seccion-nota">Sin ubicación registrada.</p>
          )}
        </SeccionColapsable>

        <SeccionColapsable titulo="Datos" abierta>
          <table className="ficha-caso-datos-tabla">
            <tbody>
              <tr>
                <th scope="row">Estado</th>
                <td>{etiquetaEstado(solicitud.estado)}</td>
              </tr>
              <tr>
                <th scope="row">Publicada</th>
                <td>{formatearFecha(solicitud.creado_en)}</td>
              </tr>
              <tr>
                <th scope="row">Reclamación</th>
                <td>{reclTexto}</td>
              </tr>
              <tr>
                <th scope="row">Alcance</th>
                <td>{textoAlcance(expediente)}</td>
              </tr>
              {solicitud.datos_cerrados ? (
                <tr>
                  <th scope="row">Edición</th>
                  <td>Cerrada</td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </SeccionColapsable>
        </BarraScroll>
      </aside>

      <section className="ficha-crm-centro" aria-label="Actividad del caso">
        <div className="ficha-crm-pestanias" role="tablist" aria-label="Partes del caso">
          <button
            type="button"
            role="tab"
            aria-selected={pestania === "cotizacion"}
            className={cn("ficha-crm-pestania", pestania === "cotizacion" && "es-activa")}
            onClick={() => setPestania("cotizacion")}
          >
            Cotización
            {nCotizaciones > 0 ? <span className="ficha-crm-pestania-n">{nCotizaciones}</span> : null}
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={pestania === "servicio"}
            className={cn("ficha-crm-pestania", pestania === "servicio" && "es-activa")}
            onClick={() => setPestania("servicio")}
          >
            Servicio
          </button>
        </div>

        <div className="ficha-crm-centro-cuerpo" role="tabpanel">
          <BarraScroll>
          {pestania === "cotizacion" ? <PestaniaCotizacion expediente={expediente} /> : null}
          {pestania === "servicio" ? (
            <PestaniaServicio
              expediente={expediente}
              cuentas={cuentas}
              reclamacionAbierta={reclamacionAbierta}
              onActualizado={onActualizado}
              onAbrirMarcas={() => setMarcaAbierta(true)}
            />
          ) : null}
          </BarraScroll>
        </div>
      </section>
      <ModalMarcasCaso
        expediente={expediente}
        abierto={marcaAbierta}
        onCerrar={() => setMarcaAbierta(false)}
        onActualizado={onActualizado}
      />
      {mapaAbierto ? (
        <Dialog open={mapaAbierto} onOpenChange={setMapaAbierto}>
          <DialogContent className="sm:max-w-xl" showCloseButton>
            <DialogHeader>
              <DialogTitle>Ubicación del servicio</DialogTitle>
              <DialogDescription>{direccionMapa}</DialogDescription>
            </DialogHeader>
<<<<<<< HEAD
            <MapaCaso direccion={direccionMapa} />
=======
            <MapaCaso
              direccion={direccionMapa}
              lat={solicitud.ubicacion?.latitud}
              lng={solicitud.ubicacion?.longitud}
            />
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
          </DialogContent>
        </Dialog>
      ) : null}
    </div>
  );
}

function ModalMarcasCaso({
  expediente,
  abierto,
  onCerrar,
  onActualizado,
}: {
  expediente: ExpedienteTrabajo;
  abierto: boolean;
  onCerrar: () => void;
  onActualizado: (siguiente: ExpedienteTrabajo) => void;
}) {
  const [marcaExpandida, setMarcaExpandida] = useState<string | null>(null);
  const [feedbackPie, setFeedbackPie] = useState<FeedbackMarcaCasoModal | null>(null);
  const [pestaniaMarcas, setPestaniaMarcas] = useState<PestaniaMarcasModal>("registrar");
  const nMarcas = expediente.marcas.length;

  useEffect(() => {
    if (!abierto) {
      setMarcaExpandida(null);
      setFeedbackPie(null);
      setPestaniaMarcas("registrar");
    }
  }, [abierto]);

  useEffect(() => {
    if (feedbackPie?.tipo === "ok") setPestaniaMarcas("ver");
  }, [feedbackPie]);

  function alternarMarca(id: string) {
    setMarcaExpandida((actual) => (actual === id ? null : id));
  }

  return (
    <Dialog
      open={abierto}
      onOpenChange={(siguiente) => {
        if (!siguiente) onCerrar();
      }}
    >
      <DialogContent className="modal-cotizacion modal-marcas-caso gap-0 overflow-hidden p-0 sm:max-w-lg">
        <DialogHeader className="modal-cotizacion-cab">
          <DialogTitle>Marcas del caso</DialogTitle>
          <DialogDescription>Advertencias y sanciones ligadas a este trabajo.</DialogDescription>
        </DialogHeader>
        <div className="ficha-crm-pestanias" role="tablist" aria-label="Marcas del caso">
          <button
            type="button"
            role="tab"
            id="marca-caso-tab-registrar"
            aria-selected={pestaniaMarcas === "registrar"}
            aria-controls="marca-caso-panel"
            className={cn("ficha-crm-pestania", pestaniaMarcas === "registrar" && "es-activa")}
            onClick={() => setPestaniaMarcas("registrar")}
          >
            Registrar Marca
          </button>
          <button
            type="button"
            role="tab"
            id="marca-caso-tab-ver"
            aria-selected={pestaniaMarcas === "ver"}
            aria-controls="marca-caso-panel"
            className={cn("ficha-crm-pestania", pestaniaMarcas === "ver" && "es-activa")}
            onClick={() => setPestaniaMarcas("ver")}
          >
            Ver Marcas
            {nMarcas > 0 ? <span className="ficha-crm-pestania-n">{nMarcas}</span> : null}
          </button>
        </div>
        <div
          id="marca-caso-panel"
          role="tabpanel"
          aria-labelledby={pestaniaMarcas === "ver" ? "marca-caso-tab-ver" : "marca-caso-tab-registrar"}
          className={cn(
            "modal-marcas-caso-cuerpo",
            pestaniaMarcas === "ver" ? "modal-marcas-caso-cuerpo--ver" : "modal-marcas-caso-cuerpo--registrar",
          )}
        >
          {pestaniaMarcas === "registrar" ? (
            <FormMarcaCaso
              solicitudId={expediente.solicitud.id}
              onFeedback={setFeedbackPie}
              onActualizado={async (siguiente) => onActualizado(siguiente)}
              pie={
                feedbackPie ? (
                  <p
                    className={cn(
                      "modal-marcas-caso-feedback",
                      feedbackPie.tipo === "ok" ? "modal-marcas-caso-feedback--ok" : "modal-marcas-caso-feedback--error",
                    )}
                    role={feedbackPie.tipo === "ok" ? "status" : "alert"}
                  >
                    {feedbackPie.texto}
                  </p>
                ) : null
              }
            />
          ) : (
            <BarraScroll className="modal-marcas-caso-tabla-wrap ficha-crm-tabla-wrap">
              <table className="ficha-crm-tabla ficha-crm-tabla-estatica modal-marcas-caso-tabla">
                <thead>
                  <tr>
                    <th scope="col">Tipo</th>
                    <th scope="col">Perfil</th>
                    <th scope="col">Registro</th>
                  </tr>
                </thead>
                <tbody>
                  {nMarcas === 0 ? (
                    <tr className="fila-vacia">
                      <td colSpan={3}>
                        <p className="vacio modal-marcas-caso-vacio">Sin marcas sobre este caso.</p>
                      </td>
                    </tr>
                  ) : (
                    expediente.marcas.map((m) => {
                      const abierta = marcaExpandida === m.id;
                      return (
                        <Fragment key={m.id}>
                          <tr
                            className={cn("modal-marcas-caso-fila", abierta && "modal-marcas-caso-fila--abierta")}
                            tabIndex={0}
                            aria-expanded={abierta}
                            aria-label={`${m.tipo === "advertencia" ? "Advertencia" : "Sanción"} — ${m.etiqueta}`}
                            onClick={() => alternarMarca(m.id)}
                            onKeyDown={(evento) => {
                              if (evento.key === "Enter" || evento.key === " ") {
                                evento.preventDefault();
                                alternarMarca(m.id);
                              }
                            }}
                          >
                            <td>
                              <span
                                className={cn(
                                  "pastilla",
                                  m.tipo === "advertencia" ? "pastilla-acento" : "pastilla-bloqueada",
                                )}
                              >
                                {m.tipo === "advertencia" ? "Advertencia" : "Sanción"}
                              </span>
                            </td>
                            <td className="modal-marcas-caso-perfil">
                              {m.perfil_afectado === "cliente" ? "Cliente" : "Proveedor"}
                            </td>
                            <td className="modal-marcas-caso-fecha celda-fecha">{formatearFechaHora(m.creada_en)}</td>
                          </tr>
                          {abierta ? (
                            <tr className="modal-marcas-caso-detalle">
                              <td colSpan={3}>
                                <div className="modal-marcas-caso-detalle-cuerpo">
                                  <span className="modal-marcas-caso-etiqueta">{m.etiqueta}</span>
                                  {m.descripcion ? (
                                    <p className="modal-marcas-caso-descripcion">{m.descripcion}</p>
                                  ) : null}
                                </div>
                              </td>
                            </tr>
                          ) : null}
                        </Fragment>
                      );
                    })
                  )}
                </tbody>
              </table>
            </BarraScroll>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

function PestaniaCotizacion({ expediente }: { expediente: ExpedienteTrabajo }) {
  const lista = cotizacionesOrdenadas(expediente.cotizaciones);
  const [indice, setIndice] = useState<number | null>(null);

  return (
    <>
      <div className="ficha-crm-tabla-wrap">
        <table className="ficha-crm-tabla ficha-cotizacion-tabla">
          <thead>
            <tr>
              <th scope="col">Proveedor</th>
              <th scope="col">Costo</th>
              <th scope="col">Enviada</th>
            </tr>
          </thead>
          <tbody>
            {lista.length === 0 ? (
              <tr className="fila-vacia">
                <td colSpan={3}>
                  <p className="vacio">Aún no hay cotizaciones en este caso.</p>
                </td>
              </tr>
            ) : (
              lista.map((cotizacion, i) => (
                <tr
                  key={cotizacion.id}
                  tabIndex={0}
                  aria-label={`Ver cotización de ${cotizacion.proveedor}`}
                  onClick={() => setIndice(i)}
                  onKeyDown={(evento) => {
                    if (evento.key === "Enter" || evento.key === " ") {
                      evento.preventDefault();
                      setIndice(i);
                    }
                  }}
                >
                  <td>
                    <span className="ficha-crm-caso">{cotizacion.proveedor}</span>
                  </td>
                  <td className="celda-costo">{dineroMxn(cotizacion.costo_mxn)}</td>
                  <td className="celda-fecha">{formatearFecha(cotizacion.creado_en)}</td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
      <ModalCotizacion lista={lista} indice={indice} onIndice={setIndice} onCerrar={() => setIndice(null)} />
    </>
  );
}

function ModalCotizacion({
  lista,
  indice,
  onIndice,
  onCerrar,
}: {
  lista: CotizacionTrabajo[];
  indice: number | null;
  onIndice: (indice: number) => void;
  onCerrar: () => void;
}) {
  const n = lista.length;
  const indiceActual = indice === null || n === 0 ? 0 : Math.min(Math.max(indice, 0), n - 1);
  const cotizacion = indice === null ? null : (lista[indiceActual] ?? null);

  return (
    <Dialog
      open={cotizacion !== null}
      onOpenChange={(siguiente) => {
        if (!siguiente) onCerrar();
      }}
    >
      <DialogContent className="modal-cotizacion gap-0 overflow-hidden p-0 sm:max-w-lg">
        <DialogHeader className="modal-cotizacion-cab">
          <div className="modal-cotizacion-identidad">
            {cotizacion ? (
              <AvatarCaso nombre={cotizacion.proveedor} semilla={cotizacion.perfil_proveedor_id} />
            ) : null}
            <div className="modal-cotizacion-identidad-texto">
              <DialogTitle>{cotizacion?.proveedor ?? "Cotización"}</DialogTitle>
              <DialogDescription>
                {cotizacion && n > 0 ? `Cotización ${indiceActual + 1} de ${n}` : "Detalle de la cotización"}
              </DialogDescription>
            </div>
            {cotizacion ? (
              <Pastilla tono={tonoCotizacion(cotizacion.estado)}>{etiquetaEstado(cotizacion.estado)}</Pastilla>
            ) : null}
          </div>
        </DialogHeader>
        {cotizacion ? (
          <>
            <div className="modal-cotizacion-cuerpo">
              {n > 1 ? (
                <div className="cotizacion-selector">
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={indiceActual <= 0}
                    onClick={() => onIndice(indiceActual - 1)}
                  >
                    Anterior
                  </Button>
                  <div className="cotizacion-selector-centro">
                    <Select value={cotizacion.id} onValueChange={(id) => onIndice(lista.findIndex((c) => c.id === id))}>
                      <SelectTrigger className="w-full">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {lista.map((c, i) => (
                          <SelectItem key={c.id} value={c.id}>
                            {`Cotización ${i + 1} · ${c.proveedor || "Proveedor"} · ${dineroMxn(c.costo_mxn)}`}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={indiceActual >= n - 1}
                    onClick={() => onIndice(indiceActual + 1)}
                  >
                    Siguiente
                  </Button>
                </div>
              ) : null}
              <div className="modal-cotizacion-hechos">
                <div>
                  <span>Costo</span>
                  <strong>{dineroMxn(cotizacion.costo_mxn)}</strong>
                </div>
                <div>
                  <span>Enviada</span>
                  <strong>{formatearFechaHora(cotizacion.creado_en)}</strong>
                </div>
              </div>
              <section className="modal-cotizacion-bloque">
                <h3>Propuesta</h3>
                <p>{cotizacion.descripcion || "—"}</p>
              </section>
              <section className="modal-cotizacion-bloque">
                <h3>Condiciones</h3>
                <p>{cotizacion.condiciones || "—"}</p>
              </section>
            </div>
            <DialogFooter className="modal-cotizacion-pie mx-0 mb-0">
              <Button type="button" variant="outline" onClick={onCerrar}>
                Cerrar
              </Button>
            </DialogFooter>
          </>
        ) : null}
      </DialogContent>
    </Dialog>
  );
}

function PestaniaServicio({
  expediente,
  cuentas,
  onActualizado,
  onAbrirMarcas,
}: {
  expediente: ExpedienteTrabajo;
  cuentas: UsuarioLista[];
  reclamacionAbierta?: ExpedienteTrabajo["reclamaciones"][number] | null;
  onActualizado: (siguiente: ExpedienteTrabajo) => void;
  onAbrirMarcas: () => void;
}) {
  const servicio = expediente.servicio;
  const cotizacionAceptada = expediente.cotizaciones.find((c) => c.estado === "aceptada") ?? null;
  const calCliente = servicio?.calificaciones.find((c) => c.lado === "cliente");
  const calProveedor = servicio?.calificaciones.find((c) => c.lado === "proveedor");
  const nMarcas = expediente.marcas.length;
  const cuentaProveedorId = useMemo(
    () => (servicio ? cuentaIdDePerfil(cuentas, servicio.perfil_proveedor_id, "proveedor") : null),
    [cuentas, servicio],
  );

  if (!servicio) {
    return (
      <div className="ficha-crm-tabla-wrap">
        <table className="ficha-crm-tabla ficha-crm-tabla-estatica">
          <thead>
            <tr>
              <th scope="col">Servicio</th>
              <th scope="col">Estado</th>
            </tr>
          </thead>
          <tbody>
            <tr className="fila-vacia">
              <td colSpan={2}>
                <p className="vacio">Aún no hay servicio. Nace cuando el cliente acepta una cotización.</p>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    );
  }

  return (
    <div className="ficha-crm-tabla-wrap ficha-caso-doc ficha-caso-servicio">
      <div className="ficha-caso-servicio-hechos">
        <div className="ficha-caso-proveedor">
          <AvatarCaso nombre={servicio.proveedor} semilla={servicio.perfil_proveedor_id} />
          <div className="ficha-caso-proveedor-cuerpo">
            <div className="ficha-caso-proveedor-nombre">
              <strong>{servicio.proveedor}</strong>
              <EnlaceFichaPerfil cuentaId={cuentaProveedorId} etiqueta={servicio.proveedor} />
            </div>
            <span className="ficha-crm-caso-meta ficha-caso-proveedor-meta">
<<<<<<< HEAD
              {servicio.tecnico ? `Técnico: ${servicio.tecnico}` : "Sin técnico asignado"}
=======
              <Pastilla tono={tonoEstadoServicio(servicio.estado)}>{etiquetaEstado(servicio.estado)}</Pastilla>
              <span>{servicio.tecnico ? `Técnico: ${servicio.tecnico}` : "Sin técnico asignado"}</span>
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
            </span>
          </div>
        </div>
        <dl className="ficha-caso-servicio-props">
          <div className="ficha-caso-servicio-prop">
            <dt>Etapa</dt>
            <dd>{etiquetaEstado(servicio.estado)}</dd>
          </div>
          <div className="ficha-caso-servicio-prop">
            <dt>Inicio</dt>
            <dd>{formatearFecha(servicio.creado_en)}</dd>
          </div>
          <div className="ficha-caso-servicio-prop">
            <dt>Costo</dt>
            <dd>{cotizacionAceptada ? dineroMxn(cotizacionAceptada.costo_mxn) : "—"}</dd>
          </div>
        </dl>
        <Button
          type="button"
          variant="outline"
          size="sm"
          className="ficha-caso-btn-marcas"
          aria-label={nMarcas > 0 ? `Marcas del caso (${nMarcas})` : "Marcas del caso"}
          onClick={onAbrirMarcas}
        >
          <FlagIcon />
          Sanción
        </Button>
      </div>

      <SeccionColapsable
        titulo="Informe"
        colapsable={false}
        cuerpoClassName={!servicio.informe ? "ficha-crm-seccion-cuerpo--centrado" : undefined}
      >
        {servicio.informe ? (
          <>
            <p className="ficha-crm-caso-meta">
              {tituloTipoInforme(servicio.informe.tipo)}
              {servicio.informe.detalle_pieza ? ` · Pieza: ${servicio.informe.detalle_pieza}` : ""}
              {servicio.informe.fecha ? ` · ${formatearFecha(servicio.informe.fecha)}` : ""}
            </p>
            <p className="ficha-caso-descripcion">{servicio.informe.descripcion}</p>
          </>
        ) : (
          <p className="ficha-crm-seccion-nota">Sin informe registrado.</p>
        )}
      </SeccionColapsable>

      <div className="ficha-caso-servicio-par">
        <SeccionColapsable
          titulo="Calificaciones"
          colapsable={false}
          className="ficha-crm-seccion-calificaciones"
          cuerpoClassName={servicio.calificaciones.length === 0 ? "ficha-crm-seccion-cuerpo--centrado" : undefined}
        >
          {servicio.calificaciones.length === 0 ? (
            <p className="ficha-crm-seccion-nota">Calificaciones pendientes.</p>
          ) : (
            <>
              <dl className="props-crm">
                <dt>Cliente</dt>
                <dd>
                  {calCliente ? `${calCliente.valor}${calCliente.es_automatica ? " · automática" : ""}` : "—"}
                </dd>
                <dt>Proveedor</dt>
                <dd>
                  {calProveedor ? `${calProveedor.valor}${calProveedor.es_automatica ? " · automática" : ""}` : "—"}
                </dd>
              </dl>
              {calCliente?.es_automatica || calProveedor?.es_automatica ? (
                <p className="ficha-crm-seccion-nota">4.5 si no calificó (automática).</p>
              ) : null}
            </>
          )}
        </SeccionColapsable>

        <BloqueReclamaciones expediente={expediente} onActualizado={onActualizado} />
      </div>

    </div>
  );
}

function BloqueReclamaciones({
  expediente,
  onActualizado,
}: {
  expediente: ExpedienteTrabajo;
  onActualizado: (siguiente: ExpedienteTrabajo) => void;
}) {
  const lista = expediente.reclamaciones;
  const n = lista.length;
  const [indice, setIndice] = useState(0);
  const indiceClamped = n === 0 ? 0 : Math.min(indice, n - 1);
  const actual = n > 0 ? lista[indiceClamped] : null;
  const hayAbierta = lista.some((r) => r.estado === "abierta");

  function ir(delta: number) {
    if (n < 2) return;
    setIndice((actualIndice) => {
      const base = Math.min(actualIndice, n - 1);
      return (base + delta + n) % n;
    });
  }

  const navegacion =
    n > 1 ? (
      <div className="ficha-caso-reclamacion-nav" role="group" aria-label="Reclamaciones del caso">
        <button
          type="button"
          className="ficha-caso-reclamacion-nav-btn"
          aria-label="Reclamación anterior"
          onClick={() => ir(-1)}
        >
          <ChevronLeftIcon />
        </button>
        <span className="ficha-caso-reclamacion-nav-pos">
          {indiceClamped + 1} / {n}
        </span>
        <button
          type="button"
          className="ficha-caso-reclamacion-nav-btn"
          aria-label="Reclamación siguiente"
          onClick={() => ir(1)}
        >
          <ChevronRightIcon />
        </button>
      </div>
    ) : null;

  const extra =
    actual || navegacion ? (
      <div className="ficha-crm-seccion-cab-extra">
        {actual ? (
          <span className={cn("ficha-caso-reclamacion-estado", actual.estado === "abierta" && "es-abierta")}>
            {actual.estado === "abierta" ? "Abierta" : "Cerrada"}
          </span>
        ) : null}
        {navegacion}
      </div>
    ) : null;

  return (
    <SeccionColapsable
      titulo="Reclamación"
      colapsable={false}
      variante="reclamacion"
      extra={extra}
      cabeceraDestacada={hayAbierta}
      cuerpoClassName={n === 0 ? "ficha-crm-seccion-cuerpo--centrado" : undefined}
    >
      {!actual ? (
        <p className="ficha-crm-seccion-nota">Sin reclamaciones enviadas.</p>
      ) : (
        <article className={cn("ficha-caso-reclamacion", actual.estado === "abierta" && "es-abierta")}>
          <div className="ficha-caso-reclamacion-cab">
            <span className={cn("pastilla", actual.lado === "cliente" ? "pastilla-acento" : "pastilla")}>
              {actual.lado === "cliente" ? "Cliente" : "Proveedor"}
            </span>
            {actual.reclamante ? (
              <span className="ficha-caso-reclamacion-reclamante">{actual.reclamante}</span>
            ) : null}
          </div>
          <p className="ficha-caso-reclamacion-texto">
            {actual.categoria_etiqueta}: {actual.motivo}
          </p>
          <div className="ficha-caso-reclamacion-fecha">
            <time dateTime={actual.creada_en ?? undefined}>{formatearFechaHora(actual.creada_en)}</time>
          </div>
          {actual.estado === "abierta" ? (
            <FormCerrarReclamacion
              solicitudId={expediente.solicitud.id}
              reclamacion={actual}
              onActualizado={async (siguiente) => onActualizado(siguiente)}
            />
          ) : null}
        </article>
      )}
    </SeccionColapsable>
  );
}

function SeccionColapsable({
  titulo,
  abierta = true,
  colapsable = true,
  variante,
  extra,
  cabeceraDestacada = false,
  className,
  cuerpoClassName,
  children,
}: {
  titulo: string;
  abierta?: boolean;
  colapsable?: boolean;
  variante?: "reclamacion";
  extra?: ReactNode;
  cabeceraDestacada?: boolean;
  className?: string;
  cuerpoClassName?: string;
  children: ReactNode;
}) {
  const [abierto, setAbierto] = useState(abierta);
  const mostrarCuerpo = colapsable ? abierto : true;
  return (
    <section
      className={cn(
        "ficha-crm-seccion",
        !colapsable && "ficha-crm-seccion-fija",
        variante === "reclamacion" && "ficha-crm-seccion-reclamacion",
        cabeceraDestacada && "ficha-crm-seccion-reclamacion--abierta",
        className,
      )}
    >
      {colapsable ? (
        extra ? (
          <div className="ficha-crm-seccion-cab ficha-crm-seccion-cab--con-estado">
            <button
              type="button"
              className="ficha-crm-seccion-cab-toggle"
              aria-expanded={abierto}
              onClick={() => setAbierto((v) => !v)}
            >
              <span aria-hidden>{abierto ? "▾" : "▸"}</span>
              <span>{titulo}</span>
            </button>
            <div className="ficha-crm-seccion-cab-extra">{extra}</div>
          </div>
        ) : (
          <button type="button" className="ficha-crm-seccion-cab" aria-expanded={abierto} onClick={() => setAbierto((v) => !v)}>
            <span aria-hidden>{abierto ? "▾" : "▸"}</span>
            <span>{titulo}</span>
          </button>
        )
      ) : (
        <div className={cn("ficha-crm-seccion-cab ficha-crm-seccion-cab--fija", extra && "ficha-crm-seccion-cab--con-estado")}>
          <span className="ficha-crm-seccion-cab-titulo">{titulo}</span>
          {extra}
        </div>
      )}
      {mostrarCuerpo ? <div className={cn("ficha-crm-seccion-cuerpo", cuerpoClassName)}>{children}</div> : null}
    </section>
  );
}

function tonoCotizacion(estado: string): TonoPastilla {
  const k = estado.toLowerCase();
  if (k === "aceptada" || k === "elegida") return "positiva";
  if (k === "rechazada" || k === "vencida") return "negativa";
  if (k === "enviada") return "acento";
  return "neutra";
}

function EnlaceFichaPerfil({ cuentaId, etiqueta }: { cuentaId: string | null; etiqueta: string }) {
  if (!cuentaId) return null;
  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <Button
          type="button"
          variant="outline"
          size="icon-sm"
          className="btn-ficha-perfil"
          aria-label={`Ver ficha de ${etiqueta}`}
          asChild
        >
          <Link to={`/admin/usuarios/${cuentaId}`}>
            <UserRoundIcon className="size-4" />
          </Link>
        </Button>
      </TooltipTrigger>
      <TooltipContent side="bottom">Ver ficha</TooltipContent>
    </Tooltip>
  );
}

function AvatarCaso({
  nombre,
  semilla,
  className,
}: {
  nombre: string;
  semilla: string;
  className?: string;
}) {
  return (
    <span className={cn("avatar", className)} style={{ "--h": hueDeId(semilla) } as CSSProperties} aria-hidden>
      {iniciales(nombre) || "?"}
    </span>
  );
}
