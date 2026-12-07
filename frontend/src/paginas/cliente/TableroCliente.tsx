import { useEffect, useMemo, useState, type CSSProperties } from "react";
import { LuArrowUpRight, LuFileCheck, LuInbox, LuTimer, LuWrench } from "react-icons/lu";
import { Link } from "react-router-dom";
import { useAdminTopbarAcciones, useAdminTopbarSubtitulo, useAdminTopbarTitulo } from "../../admin/AdminTopbar";
import { Button } from "@/components/ui/button";
import { BarraScroll } from "../../components/BarraScroll";
import {
  cotizacionesSolicitud,
  historialPropio,
  listarSolicitudes,
  obtenerServicio,
  servicioEstaActivo,
  type HistorialItem,
  type ReclamacionServicio,
  type ServicioDetalle,
  textoPedido,
  type Solicitud,
} from "../../api";
import { esPendienteInforme, tituloEstado } from "../../utilidades/formato";
import { Anillo, MiniStat, Stat, type Tono } from "../TableroAdmin";

type CotizacionPendiente = { solicitud: Solicitud; pendientes: number };
type ReclamacionPendiente = { servicio: ServicioDetalle; reclamacion: ReclamacionServicio };

export function TableroCliente() {
  const [solicitudes, setSolicitudes] = useState<Solicitud[]>([]);
  const [porElegir, setPorElegir] = useState<CotizacionPendiente[]>([]);
  const [porCalificar, setPorCalificar] = useState<ServicioDetalle[]>([]);
  const [reclamaciones, setReclamaciones] = useState<ReclamacionPendiente[]>([]);
  const [historial, setHistorial] = useState<HistorialItem[]>([]);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState("");

  useAdminTopbarTitulo("Inicio");
  useAdminTopbarSubtitulo("Elige cotizaciones, califica servicios o publica una solicitud.");
  const accionesInicio = useMemo(
    () => (
      <Button asChild size="sm">
        <Link to="/cliente/trabajos">Ir a trabajos</Link>
      </Button>
    ),
    [],
  );
  useAdminTopbarAcciones(accionesInicio);

  useEffect(() => {
    let activo = true;
    async function cargar() {
      const [sol, hist] = await Promise.all([listarSolicitudes(), historialPropio()]);
      const abiertas = sol.filter((s) => s.estado === "abierta");
      const [elegibles, detalles] = await Promise.all([
        Promise.all(
          abiertas.map(async (solicitud) => {
            const cots = await cotizacionesSolicitud(solicitud.id);
            return { solicitud, pendientes: cots.filter((c) => c.estado === "enviada").length };
          }),
        ),
        Promise.all(hist.map((item) => obtenerServicio(item.servicio_id).catch(() => null))),
      ]);
      if (!activo) return;
      const vivos = detalles.filter((item): item is ServicioDetalle => item !== null);
      setSolicitudes(sol);
      setHistorial(hist);
      setPorElegir(elegibles.filter((item) => item.pendientes > 0));
      setPorCalificar(
        vivos.filter((item) => {
          const estado = item.estado.toLowerCase();
          if (estado === "cancelado" || !item.informe) return false;
          const mia = item.calificaciones.find((c) => c.lado === "cliente");
          return !mia || mia.es_automatica;
        }),
      );
      setReclamaciones(
        vivos.flatMap((servicio) => {
          const abiertasServicio = servicio.reclamaciones_abiertas ?? (servicio.reclamacion_abierta ? [servicio.reclamacion_abierta] : []);
          return abiertasServicio.map((reclamacion) => ({ servicio, reclamacion }));
        }),
      );
    }
    cargar()
      .catch((causa: unknown) => {
        if (!activo) return;
        setError(causa instanceof Error ? causa.message : "No se pudo consultar el inicio");
      })
      .finally(() => {
        if (activo) setCargando(false);
      });
    return () => {
      activo = false;
    };
  }, []);

  const abiertas = solicitudes.filter((s) => s.estado === "abierta").length;
  const cotizaciones = porElegir.reduce((suma, item) => suma + item.pendientes, 0);
  const activos = historial.filter((h) => servicioEstaActivo(h.estado));
  const porInforme = activos.filter((h) => esPendienteInforme(h.estado)).length;
  const porEstado = useMemo(() => conteoEstados(historial), [historial]);
  const totalServicios = porEstado.reduce((suma, item) => suma + item.valor, 0);

  return (
    <section className="hub-page vista-inicio">
      {error ? <p className="error">{error}</p> : null}
      <div className="escenas">
        <div className="escena activa" role="region" aria-label="Panel del cliente">
          <BarraScroll className="escena-scroll">
            <div className="lienzo">
              <div className="stats">
                <Stat icono={<LuInbox aria-hidden />} etiqueta="Abiertas" valor={abiertas} tono="info" cargando={cargando} retraso={0} />
                <Stat
                  icono={<LuFileCheck aria-hidden />}
                  etiqueta="Por elegir"
                  valor={cotizaciones}
                  tono={cotizaciones > 0 ? "medio" : "neutro"}
                  cargando={cargando}
                  retraso={40}
                />
                <Stat icono={<LuTimer aria-hidden />} etiqueta="Activos" valor={activos.length} tono="acento" cargando={cargando} retraso={80} />
                <Stat
                  icono={<LuWrench aria-hidden />}
                  etiqueta="Informe"
                  valor={porInforme}
                  tono={porInforme > 0 ? "alto" : "ok"}
                  cargando={cargando}
                  retraso={120}
                />
              </div>

              <div className="zona-pendientes">
                <ListaPendientes
                  titulo="Llegó una cotización"
                  enlace="/cliente/trabajos?etapa=solicitud"
                  enlaceTexto="Trabajos"
                  vacio="Cuando un proveedor cotice, te avisamos aquí y por correo."
                  cargando={cargando}
                  retraso={140}
                  filas={porElegir.map((item) => ({
                    key: item.solicitud.id,
                    to: `/cliente/solicitudes/${item.solicitud.id}`,
                    titulo: item.solicitud.titulo,
                    meta: textoPedido(item.solicitud.intencion, item.solicitud.sintoma, item.solicitud.categoria),
                    dato: item.pendientes === 1 ? "1 cotización" : `${item.pendientes} cotizaciones`,
                  }))}
                />

                <ListaPendientes
                  titulo="Calificar un servicio"
                  enlace="/cliente/trabajos?etapa=servicio"
                  enlaceTexto="Trabajos"
                  vacio="Cuando haya informe, califica aquí. El 4.5 automático no cuenta como reputación."
                  cargando={cargando}
                  retraso={180}
                  filas={porCalificar.map((item) => ({
                    key: item.id,
                    to: `/cliente/solicitudes/${item.solicitud_id}`,
                    titulo: item.titulo,
                    meta: [item.proveedor, tituloEstado(item.estado)].filter(Boolean).join(" · "),
                    dato: "Calificar",
                  }))}
                />

                <ListaPendientes
                  titulo="Reclamaciones abiertas"
                  enlace="/cliente/trabajos?etapa=servicio"
                  enlaceTexto="Trabajos"
                  vacio="No hay reclamaciones abiertas."
                  cargando={cargando}
                  retraso={220}
                  filas={reclamaciones.map((item) => ({
                    key: item.reclamacion.id,
                    to: `/cliente/solicitudes/${item.servicio.solicitud_id}`,
                    titulo: item.servicio.titulo,
                    meta: item.reclamacion.categoria_etiqueta,
                    dato: item.reclamacion.lado === "proveedor" ? "Proveedor" : "Tuya",
                  }))}
                />
              </div>

              <article className="card card-franja aparece" style={{ "--d": "260ms" } as CSSProperties}>
                <header className="card-cab">
                  <div className="card-titulos">
                    <h2>Servicios</h2>
                  </div>
                  <Link to="/cliente/trabajos?etapa=servicio" className="card-link">
                    Ver <LuArrowUpRight aria-hidden />
                  </Link>
                </header>
                {cargando ? (
                  <div className="franja-cuerpo">
                    <span className="hueso hueso-anillo" />
                    <span className="hueso hueso-bloque" />
                  </div>
                ) : totalServicios === 0 ? (
                  <p className="vacio">Aún no hay servicios registrados.</p>
                ) : (
                  <div className="franja-cuerpo">
                    <Anillo
                      centroValor={String(totalServicios)}
                      centroEtiqueta="servicios"
                      segmentos={porEstado.map((item) => ({ tono: item.tono, valor: item.valor }))}
                    />
                    <div className="franja-stats">
                      {porEstado.map((item) => (
                        <MiniStat key={item.etiqueta} etiqueta={item.etiqueta} valor={item.valor} tono={item.tono} />
                      ))}
                    </div>
                  </div>
                )}
              </article>
            </div>
          </BarraScroll>
        </div>
      </div>
    </section>
  );
}

function ListaPendientes({
  titulo,
  enlace,
  enlaceTexto,
  vacio,
  cargando,
  retraso,
  filas,
}: {
  titulo: string;
  enlace: string;
  enlaceTexto: string;
  vacio: string;
  cargando: boolean;
  retraso: number;
  filas: { key: string; to: string; titulo: string; meta: string; dato: string }[];
}) {
  return (
    <article className="card aparece" style={{ "--d": `${retraso}ms` } as CSSProperties}>
      <header className="card-cab">
        <div className="card-titulos">
          <h2>{titulo}</h2>
        </div>
        <Link to={enlace} className="card-link">
          {enlaceTexto} <LuArrowUpRight aria-hidden />
        </Link>
      </header>
      {cargando ? (
        <div className="lista-pendientes">
          <span className="hueso hueso-fila" />
          <span className="hueso hueso-fila" />
          <span className="hueso hueso-fila" />
        </div>
      ) : filas.length === 0 ? (
        <p className="vacio">{vacio}</p>
      ) : (
        <div className="lista-pendientes">
          {filas.map((fila) => (
            <FilaPendiente key={fila.key} to={fila.to} titulo={fila.titulo} meta={fila.meta} dato={fila.dato} />
          ))}
        </div>
      )}
    </article>
  );
}

function FilaPendiente({
  to,
  titulo,
  meta,
  dato,
}: {
  to: string;
  titulo: string;
  meta: string;
  dato: string;
}) {
  return (
    <Link to={to} className="pendiente-fila">
      <span className="pendiente-titulo" title={titulo}>
        {titulo}
      </span>
      <span className="pendiente-dato">{dato}</span>
      <span className="pendiente-meta" title={meta}>
        {meta}
      </span>
    </Link>
  );
}

function conteoEstados(historial: HistorialItem[]): { etiqueta: string; valor: number; tono: Tono }[] {
  const conteo = { pendiente: 0, enCurso: 0, informe: 0, cerrados: 0, cancelados: 0 };
  for (const item of historial) {
    const estado = item.estado.toLowerCase();
    if (estado === "por_cotizar" || estado === "cotizada" || estado === "pendiente") conteo.pendiente += 1;
    else if (estado === "en_curso") conteo.enCurso += 1;
    else if (esPendienteInforme(estado)) conteo.informe += 1;
    else if (estado === "cerrado") conteo.cerrados += 1;
    else if (estado === "cancelado") conteo.cancelados += 1;
  }
  const filas: { etiqueta: string; valor: number; tono: Tono }[] = [
    { etiqueta: "Pendiente", valor: conteo.pendiente, tono: "info" },
    { etiqueta: "En curso", valor: conteo.enCurso, tono: "acento" },
    { etiqueta: "Informe", valor: conteo.informe, tono: "alto" },
    { etiqueta: "Cerrados", valor: conteo.cerrados, tono: "ok" },
    { etiqueta: "Cancelados", valor: conteo.cancelados, tono: "critico" },
  ];
  return filas.filter((fila) => fila.valor > 0);
}
