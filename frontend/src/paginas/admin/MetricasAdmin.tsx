import { useCallback, useEffect, useMemo, useState, type PointerEvent as Puntero } from "react";
import {
  listarTrabajosAdmin,
  obtenerIngresosAdmin,
  obtenerTableroAdmin,
  type CoberturaCategoriaItem,
  type CoberturaParItem,
  type IngresosAdmin,
  type InicioAdmin,
  type TableroAdminOut,
  type TrabajoLista,
} from "../../api";
import {
  AvisoLista,
  BarraLista,
  EstadoLista,
  FiltroLista,
  ListaScroll,
  PieLista,
  VistaLista,
} from "../../vista-lista/VistaLista";
import { GraficaArea, type Tono } from "../TableroAdmin";
import { dineroMxn } from "../../utilidades/formato";
import "./metricas-admin.css";

const entero = new Intl.NumberFormat("es-MX");
const tasaFmt = new Intl.NumberFormat("es-MX", {
  style: "percent",
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
});

const ESCALA: { id: string; etiqueta: string }[] = [
  { id: "menos-2", etiqueta: "< $2 mil" },
  { id: "2-a-8", etiqueta: "$2–8 mil" },
  { id: "8-a-25", etiqueta: "$8–25 mil" },
  { id: "25-mas", etiqueta: "≥ $25 mil" },
];

const TONOS: Tono[] = ["acento", "ok", "medio", "alto", "critico"];

type Periodo = "7d" | "30d" | "todo";

const PERIODOS: { valor: Periodo; etiqueta: string }[] = [
  { valor: "7d", etiqueta: "7 días" },
  { valor: "30d", etiqueta: "30 días" },
  { valor: "todo", etiqueta: "Siempre" },
];

type FilaTramo = {
  id: string;
  etiqueta: string;
  cierres: number;
  base: number;
  comision: number;
};

type FilaCategoria = {
  nombre: string;
  abiertas: number;
  proveedores: number | null;
  comision: number;
  base: number;
  cierres: number;
  parte: number;
  hueco: boolean;
};

function indiceTramo(costo: number): number {
  if (costo < 2000) return 0;
  if (costo < 8000) return 1;
  if (costo < 25000) return 2;
  return 3;
}

function tasaDe(comision: number, base: number): string {
  if (base <= 0) return "—";
  return tasaFmt.format(comision / base);
}

function diasDe(periodo: Periodo): number {
  if (periodo === "7d") return 7;
  return 30;
}

function etiquetaPeriodo(periodo: Periodo): string {
  return PERIODOS.find((p) => p.valor === periodo)?.etiqueta ?? "30 días";
}

function etiquetasDias(n: number): string[] {
  if (n <= 7) return Array.from({ length: n }, (_, i) => String(i + 1));
  return ["1", "5", "10", "15", "20", "25", "30"].filter((marca) => Number(marca) <= n);
}

function recortarSerie(valores: number[], dias: number) {
  const serie = valores.slice(-Math.min(dias, valores.length));
  return { serie, total: serie.reduce((a, b) => a + b, 0), etiquetas: etiquetasDias(serie.length) };
}

function serieDiaria(trabajos: TrabajoLista[], dias: number, pred: (caso: TrabajoLista) => boolean): number[] {
  const out = Array.from({ length: dias }, () => 0);
  const ahora = Date.now();
  for (const caso of trabajos) {
    if (!pred(caso) || !caso.creado_en) continue;
    const delta = Math.floor((ahora - new Date(caso.creado_en).getTime()) / 86_400_000);
    if (delta >= 0 && delta < dias) out[dias - 1 - delta] += 1;
  }
  return out;
}

function agruparTramos(ingresos: IngresosAdmin | null): FilaTramo[] {
  const filas: FilaTramo[] = ESCALA.map((tramo) => ({ ...tramo, cierres: 0, base: 0, comision: 0 }));
  for (const item of ingresos?.comisiones ?? []) {
    const fila = filas[indiceTramo(item.costo_mxn)];
    fila.cierres += 1;
    fila.base += item.costo_mxn;
    fila.comision += item.comision_mxn;
  }
  return filas;
}

function filasCategoria(
  inicio: InicioAdmin | null,
  cobertura: CoberturaCategoriaItem[],
  dias: number,
): FilaCategoria[] {
  const porNombre = new Map(cobertura.map((item) => [item.nombre, item]));
  const recortadas = (inicio?.categorias ?? []).map((categoria) => {
    const recorte = recortarSerie(categoria.comision.serie, dias);
    const factor = categoria.comision.total > 0 ? recorte.total / categoria.comision.total : 0;
    const coberturaItem = porNombre.get(categoria.nombre);
    return {
      nombre: categoria.nombre,
      abiertas: categoria.solicitudes_abiertas,
      proveedores: coberturaItem ? coberturaItem.proveedores_activos : null,
      comision: recorte.total,
      base: categoria.comision.base * factor,
      cierres: Math.round(categoria.comision.cierres * factor),
      hueco: Boolean(coberturaItem?.sin_cobertura && categoria.solicitudes_abiertas > 0),
    };
  });
  const total = recortadas.reduce((n, fila) => n + fila.comision, 0);
  const filas = recortadas.map((fila) => ({ ...fila, parte: total > 0 ? fila.comision / total : 0 }));
  filas.sort((a, b) => b.comision - a.comision || b.abiertas - a.abiertas);
  return filas;
}

function PanelArea({
  titulo,
  total,
  nota,
  vacio,
  serie,
  etiquetas,
  tono,
  formato,
  etiqueta,
}: {
  titulo: string;
  total: string;
  nota?: string;
  vacio: string;
  serie: number[];
  etiquetas: string[];
  tono: "acento" | "ok";
  formato: (n: number) => string;
  etiqueta: string;
}) {
  const vacia = serie.every((valor) => valor <= 0);
  return (
    <article className="metricas-panel" aria-label={titulo}>
      <header className="metricas-encabezado">
        <h3>{titulo}</h3>
        <div className="metricas-cifra">
          <strong>{total}</strong>
          {nota ? <span>{nota}</span> : null}
        </div>
      </header>
      {vacia ? (
        <p className="metricas-vacio">{vacio}</p>
      ) : (
        <div className="metricas-pozo metricas-pozo-ritmo">
          <GraficaArea serie={serie} etiquetas={etiquetas} tono={tono} formato={formato} etiqueta={etiqueta} />
        </div>
      )}
    </article>
  );
}

function BarrasPares({ filas }: { filas: CoberturaParItem[] }) {
  const ordenadas = [...filas].sort(
    (a, b) => b.solicitudes_abiertas - a.solicitudes_abiertas || b.proveedores_activos - a.proveedores_activos,
  );
  const maxAbiertas = Math.max(...ordenadas.map((f) => f.solicitudes_abiertas), 1);
  const maxProveedores = Math.max(...ordenadas.map((f) => f.proveedores_activos), 1);
  return (
    <article className="metricas-panel" aria-labelledby="metricas-pares">
      <header className="metricas-encabezado">
        <h3 id="metricas-pares">Por tipo de trabajo / razón</h3>
        <span className="metricas-leyenda">
          <i data-tono="ok" /> Proveedores <i data-tono="info" /> Abiertas
          {ordenadas.some((f) => f.sin_cobertura) ? (
            <>
              {" "}
              <i data-tono="critico" /> Sin cobertura
            </>
          ) : null}
        </span>
      </header>
      {ordenadas.length === 0 ? (
        <p className="metricas-vacio">Sin pares con demanda abierta.</p>
      ) : (
        <ul className="metricas-pozo metricas-barras">
          {ordenadas.map((fila, i) => (
            <li key={`${fila.intencion}:${fila.codigo}`}>
              <div className="metricas-barra-btn metricas-barra-estatica" data-slot="metricas-barra">
                <span className="metricas-barra-etiq">
                  {fila.etiqueta}
                  <em>{fila.sin_cobertura ? "Hueco de cobertura" : ""}</em>
                </span>
                <span className="metricas-pistas" aria-hidden>
                  <span className="metricas-pista">
                    <span
                      data-tono={fila.sin_cobertura ? "critico" : TONOS[i % TONOS.length]}
                      style={{ width: `${(fila.proveedores_activos / maxProveedores) * 100}%` }}
                    />
                  </span>
                  <span className="metricas-pista metricas-pista-fina">
                    <span data-tono="info" style={{ width: `${(fila.solicitudes_abiertas / maxAbiertas) * 100}%` }} />
                  </span>
                </span>
                <span className="metricas-barra-meta">
                  {entero.format(fila.solicitudes_abiertas)} abiertas · {entero.format(fila.proveedores_activos)} proveedores
                </span>
              </div>
            </li>
          ))}
        </ul>
      )}
    </article>
  );
}

function BarrasCategoria({
  filas,
  activa,
  periodo,
  onElegir,
}: {
  filas: FilaCategoria[];
  activa: string | null;
  periodo: Periodo;
  onElegir: (nombre: string) => void;
}) {
  const maxComision = Math.max(...filas.map((f) => f.comision), 1);
  const maxAbiertas = Math.max(...filas.map((f) => f.abiertas), 1);
  return (
    <article className="metricas-panel" aria-labelledby="metricas-categorias">
      <header className="metricas-encabezado">
        <h3 id="metricas-categorias">Por categoría (derivada)</h3>
        <span className="metricas-leyenda">
          <i data-tono="acento" /> {etiquetaPeriodo(periodo)} <i data-tono="info" /> Abiertas
        </span>
      </header>
      {filas.length === 0 ? (
        <p className="metricas-vacio">Sin categorías.</p>
      ) : (
        <ul className="metricas-pozo metricas-barras">
          {filas.map((fila, i) => (
            <li key={fila.nombre}>
              <button
                type="button"
                data-slot="metricas-barra"
                className="metricas-barra-btn"
                aria-pressed={activa === fila.nombre}
                onClick={() => onElegir(fila.nombre)}
              >
                <span className="metricas-barra-etiq">
                  {fila.nombre}
                  <em>
                    {fila.comision > 0 ? dineroMxn(fila.comision) : "—"}
                    {fila.parte > 0 ? ` · ${tasaFmt.format(fila.parte)}` : ""}
                  </em>
                </span>
                <span className="metricas-pistas" aria-hidden>
                  <span className="metricas-pista">
                    <span
                      data-tono={fila.hueco ? "critico" : TONOS[i % TONOS.length]}
                      style={{ width: `${(fila.comision / maxComision) * 100}%` }}
                    />
                  </span>
                  <span className="metricas-pista metricas-pista-fina">
                    <span data-tono="info" style={{ width: `${(fila.abiertas / maxAbiertas) * 100}%` }} />
                  </span>
                </span>
                <span className="metricas-barra-meta">
                  {entero.format(fila.abiertas)} abiertas · {entero.format(fila.cierres)} cierres
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </article>
  );
}

function ColumnasTramo({ filas }: { filas: FilaTramo[] }) {
  const [hover, setHover] = useState<number | null>(null);
  const max = Math.max(...filas.map((f) => f.comision), 1);
  const w = 420;
  const h = 148;
  const pad = { t: 10, r: 6, b: 32, l: 6 };
  const innerW = w - pad.l - pad.r;
  const innerH = h - pad.t - pad.b;
  const hueco = 10;
  const barW = Math.max((innerW - hueco * (filas.length - 1)) / filas.length, 18);

  function alMover(evento: Puntero<SVGRectElement>, indice: number) {
    const caja = evento.currentTarget.ownerSVGElement;
    if (!caja) return;
    setHover(indice);
  }

  return (
    <article className="metricas-panel metricas-panel-grafica" aria-labelledby="metricas-tramos">
      <header className="metricas-encabezado">
        <h3 id="metricas-tramos">Por tamaño</h3>
      </header>
      <div className="metricas-pozo metricas-columnas">
        <svg viewBox={`0 0 ${w} ${h}`} role="img" aria-label="Comisión guardada por tramo de costo">
          {[0.25, 0.5, 0.75].map((f) => (
            <line key={f} className="rejilla" x1={pad.l} y1={pad.t + innerH * f} x2={w - pad.r} y2={pad.t + innerH * f} />
          ))}
          <line className="eje" x1={pad.l} y1={h - pad.b} x2={w - pad.r} y2={h - pad.b} />
          {filas.map((fila, i) => {
            const x = pad.l + i * (barW + hueco);
            const alto = (fila.comision / max) * innerH;
            const y = pad.t + innerH - alto;
            const tono = TONOS[i % TONOS.length];
            return (
              <g key={fila.id}>
                <rect
                  className="metricas-col"
                  data-tono={tono}
                  x={x}
                  y={y}
                  width={barW}
                  height={Math.max(alto, fila.comision > 0 ? 3 : 0)}
                  rx="3"
                  style={{ animationDelay: `${i * 60}ms` }}
                />
                <text className="metricas-col-etiq" x={x + barW / 2} y={h - 18} textAnchor="middle">
                  {fila.etiqueta}
                </text>
                <text className="metricas-col-etiq" x={x + barW / 2} y={h - 4} textAnchor="middle">
                  {entero.format(fila.cierres)}
                </text>
                <rect
                  className="captura"
                  x={x}
                  y={pad.t}
                  width={barW}
                  height={innerH}
                  onPointerMove={(e) => alMover(e, i)}
                  onPointerLeave={() => setHover(null)}
                />
              </g>
            );
          })}
        </svg>
        {hover !== null ? (
          <div
            className="grafica-tooltip"
            style={{
              left: `${((pad.l + hover * (barW + hueco) + barW / 2) / w) * 100}%`,
              top: `${((pad.t + innerH - (filas[hover].comision / max) * innerH) / h) * 100}%`,
            }}
          >
            <strong>{filas[hover].comision > 0 ? dineroMxn(filas[hover].comision) : "Sin comisión"}</strong>
            <span>
              {tasaDe(filas[hover].comision, filas[hover].base)}
              {filas[hover].base > 0 ? ` · +1 pto ${dineroMxn(filas[hover].base * 0.01)}` : ""}
            </span>
          </div>
        ) : null}
      </div>
    </article>
  );
}

function BarrasFlujo({
  titulo,
  items,
}: {
  titulo: string;
  items: { etiqueta: string; valor: number; extra?: string; tono: Tono }[];
}) {
  const max = Math.max(...items.map((i) => i.valor), 1);
  return (
    <article className="metricas-panel" aria-label={titulo}>
      <header className="metricas-encabezado">
        <h3>{titulo}</h3>
      </header>
      <ul className="metricas-pozo metricas-flujo">
        {items.map((item) => (
          <li key={item.etiqueta}>
            <span className="metricas-flujo-etiq">
              {item.etiqueta}
              <strong>{entero.format(item.valor)}</strong>
            </span>
            <span className="metricas-pista" aria-hidden>
              <span data-tono={item.tono} style={{ width: `${(item.valor / max) * 100}%` }} />
            </span>
            {item.extra ? <em>{item.extra}</em> : null}
          </li>
        ))}
      </ul>
    </article>
  );
}

export function MetricasAdmin() {
  const [tablero, setTablero] = useState<TableroAdminOut | null>(null);
  const [ingresos, setIngresos] = useState<IngresosAdmin | null>(null);
  const [trabajos, setTrabajos] = useState<TrabajoLista[]>([]);
  const [error, setError] = useState("");
  const [cargando, setCargando] = useState(true);
  const [categoria, setCategoria] = useState("todas");
  const [periodo, setPeriodo] = useState<Periodo>("30d");

  const recargar = useCallback(async () => {
    const [panel, dinero, casos] = await Promise.all([
      obtenerTableroAdmin(),
      obtenerIngresosAdmin(),
      listarTrabajosAdmin(),
    ]);
    setTablero(panel);
    setIngresos(dinero);
    setTrabajos(casos);
    setError("");
  }, []);

  useEffect(() => {
    void recargar()
      .catch((causa) => {
        setError(causa instanceof Error ? causa.message : "No se pudieron cargar las métricas");
      })
      .finally(() => setCargando(false));
  }, [recargar]);

  const inicio = tablero?.inicio ?? null;
  const kpis = tablero?.kpis ?? null;
  const dias = diasDe(periodo);
  const categorias = useMemo(
    () => filasCategoria(inicio, tablero?.cobertura_categorias ?? [], dias),
    [inicio, tablero, dias],
  );
  const tramos = useMemo(() => agruparTramos(ingresos), [ingresos]);
  const elegida = categorias.find((fila) => fila.nombre === categoria) ?? null;
  const serieOrigen = elegida
    ? (inicio?.categorias.find((fila) => fila.nombre === elegida.nombre)?.comision ?? null)
    : (inicio?.comision ?? null);
  const serie = useMemo(() => {
    if (!serieOrigen) return null;
    const recorte = recortarSerie(serieOrigen.serie, dias);
    const factor = serieOrigen.total > 0 ? recorte.total / serieOrigen.total : 0;
    return {
      total: recorte.total,
      base: serieOrigen.base * factor,
      cierres: Math.round(serieOrigen.cierres * factor),
      serie: recorte.serie,
      etiquetas: recorte.etiquetas,
    };
  }, [serieOrigen, dias]);
  const reclamos = useMemo(() => {
    const valores = serieDiaria(trabajos, dias, (caso) => caso.reclamacion !== null);
    return { ...recortarSerie(valores, dias), abiertas: trabajos.filter((c) => c.reclamacion === "abierta").length };
  }, [trabajos, dias]);
  const marcas = useMemo(() => {
    const valores = serieDiaria(trabajos, dias, (caso) => caso.hay_marca);
    return recortarSerie(valores, dias);
  }, [trabajos, dias]);

  const opcionesCategoria = useMemo(
    () => [
      { valor: "todas", etiqueta: "Todas" },
      ...categorias.map((fila) => ({ valor: fila.nombre, etiqueta: fila.nombre })),
    ],
    [categorias],
  );

  const alquiler = ingresos?.alquiler.total_mxn ?? 0;
  const cierres = ingresos?.cierres ?? 0;
  const serieVacia = !serie || serie.serie.every((valor) => valor <= 0);
  const abiertas = kpis?.solicitudes_abiertas ?? 0;
  const sinCotizacion = kpis?.solicitudes_sin_cotizacion ?? 0;
  const porElegir = kpis?.solicitudes_con_cotizacion_por_elegir ?? 0;

  function elegirCategoria(nombre: string) {
    setCategoria((actual) => (actual === nombre ? "todas" : nombre));
  }

  return (
    <VistaLista titulo="Métricas" className="vista-metricas">
      <BarraLista onActualizar={recargar}>
        <FiltroLista
          id="filtro-metricas-categoria"
          etiqueta="Categoría"
          valor={categoria}
          opciones={opcionesCategoria}
          onCambio={setCategoria}
          ancho="11rem"
        />
        <FiltroLista
          id="filtro-metricas-periodo"
          etiqueta="Fechas"
          valor={periodo}
          opciones={PERIODOS}
          onCambio={setPeriodo}
          ancho="8.5rem"
        />
      </BarraLista>
      {error ? <AvisoLista tono="error">{error}</AvisoLista> : null}
      <ListaScroll>
        {cargando ? (
          <EstadoLista variante="carga">Cargando métricas</EstadoLista>
        ) : (
          <div className="metricas-cuerpo">
            <section className="metricas-zona" aria-labelledby="metricas-ritmo">
              <header className="metricas-zona-cab">
                <h2 id="metricas-ritmo">{elegida ? `Comisión · ${elegida.nombre}` : "Comisión"}</h2>
                <div className="metricas-cifra">
                  <strong>{dineroMxn(serie?.total ?? 0)}</strong>
                  <span>
                    {serie && serie.cierres > 0
                      ? `${entero.format(serie.cierres)} cierres · ${tasaDe(serie.total, serie.base)} · ${etiquetaPeriodo(periodo)}`
                      : etiquetaPeriodo(periodo)}
                  </span>
                </div>
              </header>
              {serieVacia || !serie ? (
                <p className="metricas-vacio">Sin comisión en este periodo.</p>
              ) : (
                <div className="metricas-pozo metricas-pozo-ritmo">
                  <GraficaArea
                    serie={serie.serie}
                    etiquetas={serie.etiquetas}
                    tono="acento"
                    formato={dineroMxn}
                    etiqueta={
                      elegida
                        ? `Comisión estimada de ${elegida.nombre} · ${etiquetaPeriodo(periodo)}`
                        : `Comisión estimada · ${etiquetaPeriodo(periodo)}`
                    }
                  />
                </div>
              )}
            </section>

            <section className="metricas-zona" aria-labelledby="metricas-desglose">
              <header className="metricas-zona-cab">
                <h2 id="metricas-desglose">Desglose</h2>
              </header>
              <BarrasPares filas={tablero?.cobertura_pares ?? []} />
              <div className="metricas-rejilla metricas-rejilla-2">
                <BarrasCategoria
                  filas={categorias}
                  activa={elegida?.nombre ?? null}
                  periodo={periodo}
                  onElegir={elegirCategoria}
                />
                <ColumnasTramo filas={tramos} />
              </div>
            </section>

            <section className="metricas-zona" aria-labelledby="metricas-operacion">
              <header className="metricas-zona-cab">
                <h2 id="metricas-operacion">Operación</h2>
              </header>
              <div className="metricas-rejilla metricas-rejilla-3">
                <BarrasFlujo
                  titulo="Cartera"
                  items={[
                    {
                      etiqueta: "Abiertas",
                      valor: abiertas,
                      extra: abiertas > 0 ? `${tasaFmt.format(sinCotizacion / abiertas)} sin cotizar` : undefined,
                      tono: "info",
                    },
                    { etiqueta: "Sin cotización", valor: sinCotizacion, tono: "critico" },
                    { etiqueta: "Por elegir", valor: porElegir, tono: "medio" },
                    { etiqueta: "En curso", valor: kpis?.servicios_en_curso ?? 0, tono: "acento" },
                    { etiqueta: "Cerrados", valor: kpis?.servicios_cerrados ?? 0, tono: "ok" },
                    { etiqueta: "Cancelados", valor: kpis?.servicios_cancelados ?? 0, tono: "alto" },
                  ]}
                />
                <PanelArea
                  titulo="Reclamaciones"
                  total={entero.format(reclamos.total)}
                  nota={`${entero.format(reclamos.abiertas)} abiertas`}
                  vacio="Sin reclamaciones en este periodo."
                  serie={reclamos.serie}
                  etiquetas={reclamos.etiquetas}
                  tono="acento"
                  formato={entero.format}
                  etiqueta={`Reclamaciones · ${etiquetaPeriodo(periodo)}`}
                />
                <PanelArea
                  titulo="Marcas"
                  total={entero.format(marcas.total)}
                  nota={etiquetaPeriodo(periodo)}
                  vacio="Sin marcas en este periodo."
                  serie={marcas.serie}
                  etiquetas={marcas.etiquetas}
                  tono="ok"
                  formato={entero.format}
                  etiqueta={`Marcas · ${etiquetaPeriodo(periodo)}`}
                />
              </div>
            </section>
          </div>
        )}
      </ListaScroll>
      {!cargando ? (
        <PieLista>
          {entero.format(cierres)} cierres · {dineroMxn(alquiler)} alquiler
          {elegida ? ` · ${elegida.nombre}` : ""}
        </PieLista>
      ) : null}
    </VistaLista>
  );
}
