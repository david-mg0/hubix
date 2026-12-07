import { useCallback, useEffect, useMemo, useState } from "react";
import { ChevronRightIcon } from "lucide-react";
import { Link } from "react-router-dom";
import { listarAuditoriaAdmin, type AuditoriaEvento } from "../../api";
import {
  AvisoLista,
  BarraLista,
  EstadoLista,
  FiltroLista,
  KpisLista,
  ListaScroll,
  PieLista,
  VistaLista,
} from "../../vista-lista/VistaLista";
import { coincideBusqueda, marcaTiempo } from "../../vista-lista/orden";
import { fechaCorta, fechaDia, horaCorta } from "../../utilidades/formato";
import {
  actorVisible,
  detalleLegible,
  etiquetaAccion,
  etiquetaEntidad,
  etiquetaFuncion,
  etiquetaTipo,
  nombreVisible,
} from "./auditoria-texto";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetTitle,
} from "@/components/ui/sheet";
import "./auditoria-admin.css";

const LIMITE = 500;

type Familia = "todas" | "cuentas" | "marcas" | "dispositivos" | "historial" | "conversiones" | "tarifas" | "otras";
type Periodo = "todo" | "hoy" | "7d" | "30d";
type Tono = "positiva" | "negativa" | "alerta" | "neutra";

const FAMILIAS: { valor: Familia; etiqueta: string }[] = [
  { valor: "todas", etiqueta: "Todas" },
  { valor: "cuentas", etiqueta: "Cuentas" },
  { valor: "marcas", etiqueta: "Marcas" },
  { valor: "dispositivos", etiqueta: "Dispositivos" },
  { valor: "historial", etiqueta: "Historial" },
  { valor: "conversiones", etiqueta: "Conversiones" },
  { valor: "tarifas", etiqueta: "Tarifas" },
];

const PERIODOS: { valor: Periodo; etiqueta: string }[] = [
  { valor: "todo", etiqueta: "Siempre" },
  { valor: "hoy", etiqueta: "Hoy" },
  { valor: "7d", etiqueta: "7 días" },
  { valor: "30d", etiqueta: "30 días" },
];

export function AuditoriaAdmin() {
  const [eventos, setEventos] = useState<AuditoriaEvento[]>([]);
  const [total, setTotal] = useState(0);
  const [error, setError] = useState("");
  const [cargando, setCargando] = useState(true);
  const [cargandoMas, setCargandoMas] = useState(false);
  const [busqueda, setBusqueda] = useState("");
  const [familia, setFamilia] = useState<Familia>("todas");
  const [periodo, setPeriodo] = useState<Periodo>("todo");
  const [filtroAccion, setFiltroAccion] = useState("todas");
  const [filtroEntidad, setFiltroEntidad] = useState("todas");
  const [elegido, setElegido] = useState<AuditoriaEvento | null>(null);
  const [copiado, setCopiado] = useState("");

  const recargar = useCallback(async () => {
    const datos = await listarAuditoriaAdmin({ limite: LIMITE });
    setEventos(datos.eventos);
    setTotal(datos.total);
    setError("");
  }, []);

  useEffect(() => {
    void recargar()
      .catch((causa) => {
        setError(causa instanceof Error ? causa.message : "No se pudieron cargar los eventos");
      })
      .finally(() => setCargando(false));
  }, [recargar]);

  async function cargarMas() {
    if (cargandoMas || eventos.length >= total) return;
    setCargandoMas(true);
    try {
      const datos = await listarAuditoriaAdmin({ limite: LIMITE, desde: eventos.length });
      setTotal(datos.total);
      setEventos((previos) => {
        const ids = new Set(previos.map((evento) => evento.id));
        return [...previos, ...datos.eventos.filter((evento) => !ids.has(evento.id))];
      });
      setError("");
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo cargar el resto del registro");
    } finally {
      setCargandoMas(false);
    }
  }

  const hayOtras = useMemo(() => eventos.some((evento) => familiaDe(evento.accion) === "otras"), [eventos]);

  const opcionesAccion = useMemo(() => {
    const vistas = [...new Set(eventos.map((evento) => evento.accion))].sort((a, b) =>
      etiquetaAccion(a).localeCompare(etiquetaAccion(b), "es"),
    );
    return [{ valor: "todas", etiqueta: "Todas" }, ...vistas.map((accion) => ({ valor: accion, etiqueta: etiquetaAccion(accion) }))];
  }, [eventos]);

  const opcionesEntidad = useMemo(() => {
    const vistas = [...new Set(eventos.map((evento) => evento.entidad))].sort((a, b) =>
      etiquetaEntidad(a).localeCompare(etiquetaEntidad(b), "es"),
    );
    return [{ valor: "todas", etiqueta: "Todas" }, ...vistas.map((entidad) => ({ valor: entidad, etiqueta: etiquetaEntidad(entidad) }))];
  }, [eventos]);

  const visibles = useMemo(() => {
    return eventos
      .filter((evento) => {
        if (familia !== "todas" && familiaDe(evento.accion) !== familia) return false;
        if (filtroAccion !== "todas" && evento.accion !== filtroAccion) return false;
        if (filtroEntidad !== "todas" && evento.entidad !== filtroEntidad) return false;
        if (!dentroDePeriodo(evento.creado_en, periodo)) return false;
        return coincideBusqueda(
          busqueda,
          evento.accion,
          etiquetaAccion(evento.accion),
          evento.entidad,
          etiquetaEntidad(evento.entidad),
          evento.entidad_nombre,
          evento.entidad_id,
          evento.actor_nombre,
          evento.actor_correo,
          evento.actor_tipo,
          evento.actor_funcion,
          evento.detalle,
          detalleLegible(evento.detalle, evento.accion),
          nombreVisible(evento.entidad_nombre, evento.entidad),
          evento.id,
        );
      })
      .sort((a, b) => (marcaTiempo(b.creado_en) ?? 0) - (marcaTiempo(a.creado_en) ?? 0));
  }, [eventos, familia, filtroAccion, filtroEntidad, periodo, busqueda]);

  const grupos = useMemo(() => agrupar(visibles), [visibles]);

  const hoy = useMemo(
    () => visibles.filter((evento) => dentroDePeriodo(evento.creado_en, "hoy")).length,
    [visibles],
  );
  const actores = useMemo(() => {
    const ids = new Set(visibles.map((evento) => evento.actor_usuario_id).filter((id): id is string => Boolean(id)));
    return ids.size;
  }, [visibles]);

  const filtrosActivos =
    busqueda.trim() !== "" || familia !== "todas" || periodo !== "todo" || filtroAccion !== "todas" || filtroEntidad !== "todas";

  function restablecer() {
    setBusqueda("");
    setFamilia("todas");
    setPeriodo("todo");
    setFiltroAccion("todas");
    setFiltroEntidad("todas");
  }

  async function copiar(clave: string, texto: string) {
    try {
      await navigator.clipboard.writeText(texto);
      setCopiado(clave);
    } catch {
      setCopiado("");
    }
  }

  return (
    <VistaLista titulo="Auditoría" className="vista-auditoria" kpis={
      cargando ? undefined : (
        <KpisLista
          items={[
            { etiqueta: "Eventos", valor: total, nota: filtrosActivos ? `${visibles.length} con estos filtros` : "En el registro" },
            { etiqueta: "Hoy", valor: hoy, nota: "En esta vista" },
            { etiqueta: "Actores", valor: actores, nota: "Personas distintas" },
            {
              etiqueta: "Último",
              valor: visibles[0] ? relativo(visibles[0].creado_en) : "—",
              nota: visibles[0] ? etiquetaAccion(visibles[0].accion) : "Sin movimiento",
            },
          ]}
        />
      )
    }>
      <BarraLista
        busqueda={busqueda}
        onBusqueda={setBusqueda}
        placeholder="Buscar actor, cuenta, detalle o identificador"
        onActualizar={recargar}
      >
        <FiltroLista
          id="filtro-accion-auditoria"
          etiqueta="Acción"
          valor={filtroAccion}
          opciones={opcionesAccion}
          onCambio={setFiltroAccion}
          ancho="11rem"
        />
        <FiltroLista
          id="filtro-entidad-auditoria"
          etiqueta="Entidad"
          valor={filtroEntidad}
          opciones={opcionesEntidad}
          onCambio={setFiltroEntidad}
          ancho="9.5rem"
        />
      </BarraLista>
      <div className="auditoria-chips" role="toolbar" aria-label="Recorte de auditoría">
        {PERIODOS.map((opcion) => (
          <button
            key={opcion.valor}
            type="button"
            className="auditoria-chip"
            aria-pressed={periodo === opcion.valor}
            onClick={() => setPeriodo(opcion.valor)}
          >
            {opcion.etiqueta}
          </button>
        ))}
        <span className="auditoria-chips-sep" aria-hidden />
        {FAMILIAS.map((opcion) => (
          <button
            key={opcion.valor}
            type="button"
            className="auditoria-chip"
            aria-pressed={familia === opcion.valor}
            onClick={() => setFamilia(opcion.valor)}
          >
            {opcion.etiqueta}
          </button>
        ))}
        {hayOtras ? (
          <button
            type="button"
            className="auditoria-chip"
            aria-pressed={familia === "otras"}
            onClick={() => setFamilia("otras")}
          >
            Otras
          </button>
        ) : null}
      </div>
      {error ? <AvisoLista tono="error">{error}</AvisoLista> : null}
      <ListaScroll>
        {cargando ? (
          <EstadoLista variante="carga">Cargando auditoría</EstadoLista>
        ) : (
          <div>
            {visibles.length === 0 ? (
              eventos.length === 0 && !filtrosActivos ? (
                <EstadoLista variante="vacio" titulo="Sin eventos todavía">
                  Cuando se registren acciones de administración, aparecerán aquí.
                </EstadoLista>
              ) : (
                <EstadoLista
                  variante="filtro"
                  titulo="Nada coincide"
                  onRestablecer={filtrosActivos ? restablecer : undefined}
                >
                  {busqueda.trim()
                    ? `Ningún evento coincide con «${busqueda.trim()}».`
                    : "Ningún evento está en este filtro."}
                </EstadoLista>
              )
            ) : (
              grupos.map((grupo) => (
                <section key={grupo.etiqueta} className="auditoria-grupo" aria-label={grupo.etiqueta}>
                  <h2 className="auditoria-dia">{grupo.etiqueta}</h2>
                  {grupo.eventos.map((evento) => (
                    <button
                      key={evento.id}
                      type="button"
                      className="auditoria-evento"
                      aria-pressed={elegido?.id === evento.id}
                      onClick={() => {
                        setCopiado("");
                        setElegido(evento);
                      }}
                    >
                      <span className="auditoria-hora">{horaCorta(evento.creado_en) || "—"}</span>
                      <span className="auditoria-riel" aria-hidden>
                        <span className="auditoria-punto" data-tono={tonoAccion(evento.accion)} />
                      </span>
                      <span className="auditoria-cuerpo">
                        <p className="auditoria-titulo">{etiquetaAccion(evento.accion)}</p>
                        <p className="auditoria-ruta">
                          <strong>{actorVisible(evento.actor_nombre)}</strong>
                          <span className="auditoria-flecha" aria-hidden>
                            →
                          </span>
                          <span>{nombreVisible(evento.entidad_nombre, evento.entidad)}</span>
                          {evento.entidad_nombre ? (
                            <span className="auditoria-tipo">· {etiquetaEntidad(evento.entidad)}</span>
                          ) : null}
                        </p>
                        {lineaDetalle(evento) ? <p className="auditoria-detalle">{lineaDetalle(evento)}</p> : null}
                      </span>
                      <ChevronRightIcon className="auditoria-chevron" aria-hidden size={16} />
                    </button>
                  ))}
                </section>
              ))
            )}
            {eventos.length < total ? (
              <div className="auditoria-mas">
                <button type="button" onClick={() => void cargarMas()} disabled={cargandoMas}>
                  {cargandoMas ? "Cargando…" : `Ver más · ${eventos.length} de ${total}`}
                </button>
              </div>
            ) : null}
          </div>
        )}
      </ListaScroll>
      {!cargando && eventos.length > 0 ? (
        <PieLista>
          {cuenta(visibles.length, "evento", "eventos")} en esta vista
          {eventos.length < total
            ? ` · ${eventos.length} de ${total} cargados`
            : ` · ${cuenta(total, "evento", "eventos")} en el registro`}
        </PieLista>
      ) : null}

      <Sheet open={elegido !== null} onOpenChange={(abierto) => { if (!abierto) setElegido(null); }}>
        <SheetContent side="right" className="auditoria-hoja" showCloseButton>
          {elegido ? (
            <Recibo
              evento={elegido}
              copiado={copiado}
              onCopiar={(clave, texto) => void copiar(clave, texto)}
            />
          ) : null}
        </SheetContent>
      </Sheet>
    </VistaLista>
  );
}

function Recibo({
  evento,
  copiado,
  onCopiar,
}: {
  evento: AuditoriaEvento;
  copiado: string;
  onCopiar: (clave: string, texto: string) => void;
}) {
  const actor = actorVisible(evento.actor_nombre);
  const destino = nombreVisible(evento.entidad_nombre, evento.entidad);
  const detalle = detalleLegible(evento.detalle, evento.accion);
  const metaActor = [etiquetaTipo(evento.actor_tipo), etiquetaFuncion(evento.actor_funcion), evento.actor_correo]
    .filter(Boolean)
    .join(" · ");
  const fichaActor = evento.actor_usuario_id ? `/admin/usuarios/${evento.actor_usuario_id}` : null;
  const fichaEntidad = evento.entidad === "usuario" && evento.entidad_id ? `/admin/usuarios/${evento.entidad_id}` : null;
  const mismaFicha = fichaActor !== null && fichaActor === fichaEntidad;

  return (
    <article className="auditoria-recibo">
      <p className="auditoria-recibo-kicker">{relativo(evento.creado_en)}</p>
      <SheetTitle>{etiquetaAccion(evento.accion)}</SheetTitle>
      <SheetDescription className="auditoria-recibo-cuando">{fechaCorta(evento.creado_en)}</SheetDescription>
      <ol className="auditoria-recibo-ruta">
        <li>
          <span className="auditoria-marca" aria-hidden />
          <p>
            <small>Quién actuó</small>
            <strong>{actor}</strong>
            {metaActor ? <span>{metaActor}</span> : <span>Generado por la plataforma</span>}
          </p>
        </li>
        <li>
          <span className="auditoria-marca" aria-hidden />
          <p>
            <small>Afecta a</small>
            <strong>{destino}</strong>
            <span>{etiquetaEntidad(evento.entidad)}</span>
          </p>
        </li>
      </ol>
      <h3>Qué pasó</h3>
      <p className="auditoria-nota">{detalle ?? "No hay más información."}</p>
      <h3>Identificadores</h3>
      <dl className="auditoria-campos">
        <IdCampo
          etiqueta="Evento"
          valor={evento.id}
          copiado={copiado === "evento"}
          onCopiar={() => onCopiar("evento", evento.id)}
        />
        <IdCampo
          etiqueta="Persona"
          valor={evento.actor_usuario_id}
          copiado={copiado === "actor"}
          onCopiar={evento.actor_usuario_id ? () => onCopiar("actor", evento.actor_usuario_id!) : undefined}
        />
        <IdCampo
          etiqueta={evento.entidad === "usuario" ? "Cuenta" : "Registro"}
          valor={evento.entidad_id}
          copiado={copiado === "entidad"}
          onCopiar={evento.entidad_id ? () => onCopiar("entidad", evento.entidad_id!) : undefined}
        />
      </dl>
      {fichaActor || fichaEntidad ? (
        <div className="auditoria-fichas">
          {fichaActor ? (
            <Link className="auditoria-ficha" to={fichaActor}>
              {mismaFicha ? "Ver ficha" : "Ver ficha de quien actuó"}
            </Link>
          ) : null}
          {fichaEntidad && !mismaFicha ? (
            <Link className="auditoria-ficha" to={fichaEntidad}>
              Ver ficha de la cuenta
            </Link>
          ) : null}
        </div>
      ) : null}
    </article>
  );
}

function IdCampo({
  etiqueta,
  valor,
  copiado,
  onCopiar,
}: {
  etiqueta: string;
  valor: string | null;
  copiado: boolean;
  onCopiar?: () => void;
}) {
  return (
    <div>
      <dt>{etiqueta}</dt>
      <dd>
        {valor ? (
          <span className="auditoria-id">
            <code>{valor}</code>
            {onCopiar ? (
              <button type="button" onClick={onCopiar}>
                {copiado ? "Copiado" : "Copiar"}
              </button>
            ) : null}
          </span>
        ) : (
          "—"
        )}
      </dd>
    </div>
  );
}

function agrupar(eventos: AuditoriaEvento[]) {
  const grupos: { etiqueta: string; eventos: AuditoriaEvento[] }[] = [];
  for (const evento of eventos) {
    const etiqueta = encabezadoDia(evento.creado_en);
    const ultimo = grupos[grupos.length - 1];
    if (ultimo && ultimo.etiqueta === etiqueta) ultimo.eventos.push(evento);
    else grupos.push({ etiqueta, eventos: [evento] });
  }
  return grupos;
}

function encabezadoDia(iso: string | null): string {
  const t = marcaTiempo(iso);
  if (t === null) return "Sin fecha";
  const fecha = new Date(t);
  const texto = fechaDia(iso);
  const ahora = new Date();
  if (mismoDia(fecha, ahora)) return `Hoy · ${texto}`;
  const ayer = new Date(ahora);
  ayer.setDate(ahora.getDate() - 1);
  if (mismoDia(fecha, ayer)) return `Ayer · ${texto}`;
  return texto;
}

function relativo(iso: string | null): string {
  const t = marcaTiempo(iso);
  if (t === null) return "Sin fecha";
  const minutos = Math.round((Date.now() - t) / 60000);
  if (minutos < 1) return "Ahora";
  if (minutos < 60) return `Hace ${cuenta(minutos, "minuto", "minutos")}`;
  const horas = Math.round(minutos / 60);
  if (horas < 24) return `Hace ${cuenta(horas, "hora", "horas")}`;
  const dias = Math.round(horas / 24);
  if (dias < 7) return `Hace ${cuenta(dias, "día", "días")}`;
  return fechaDia(iso);
}

function mismoDia(a: Date, b: Date): boolean {
  return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
}

function dentroDePeriodo(iso: string | null, periodo: Periodo): boolean {
  if (periodo === "todo") return true;
  const t = marcaTiempo(iso);
  if (t === null) return false;
  if (periodo === "hoy") return mismoDia(new Date(t), new Date());
  const dias = periodo === "7d" ? 7 : 30;
  return Date.now() - t <= dias * 24 * 60 * 60 * 1000;
}

function familiaDe(accion: string): Familia {
  if (accion === "alta_cuenta" || accion === "edicion_cuenta" || accion === "baja_procesada") return "cuentas";
  if (accion === "marca" || accion === "desbloqueo") return "marcas";
  if (accion === "operacion_dispositivo") return "dispositivos";
  if (accion === "consulta_historial") return "historial";
  if (accion.startsWith("conversion_")) return "conversiones";
  if (accion === "edicion_tarifas") return "tarifas";
  return "otras";
}

function lineaDetalle(evento: AuditoriaEvento): string | null {
  const detalle = detalleLegible(evento.detalle, evento.accion);
  if (!detalle) return null;
  if (evento.accion === "marca" && evento.entidad_nombre) return null;
  return detalle;
}

function cuenta(n: number, uno: string, varios: string): string {
  return `${n} ${n === 1 ? uno : varios}`;
}

function tonoAccion(accion: string): Tono {
  if (accion.includes("baja") || accion.includes("rechaz")) return "negativa";
  if (accion.includes("marca") || accion.includes("desbloqueo")) return "alerta";
  if (accion.includes("alta") || accion.includes("autoriz")) return "positiva";
  return "neutra";
}
