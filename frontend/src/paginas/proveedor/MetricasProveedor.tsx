import { useCallback, useEffect, useState } from "react";
import { obtenerTableroProveedor, type CoberturaDemandaParItem, type KpisTableroProveedor, type TableroProveedorOut } from "../../api";
import {
  AvisoLista,
  BarraLista,
  EstadoLista,
  ListaScroll,
  VistaLista,
} from "../../vista-lista/VistaLista";
import "../admin/metricas-admin.css";

const entero = new Intl.NumberFormat("es-MX");
const decimal = new Intl.NumberFormat("es-MX", { minimumFractionDigits: 1, maximumFractionDigits: 1 });

const TONOS = ["acento", "ok", "medio", "alto", "critico"] as const;

function BarrasFlujo({
  titulo,
  items,
}: {
  titulo: string;
  items: { etiqueta: string; valor: number; extra?: string; tono?: string }[];
}) {
  const max = Math.max(...items.map((item) => item.valor), 1);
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

function BarrasDemanda({ filas }: { filas: CoberturaDemandaParItem[] }) {
  const ordenadas = [...filas].sort((a, b) => b.demanda_abierta - a.demanda_abierta);
  const maxDemanda = Math.max(...ordenadas.map((f) => f.demanda_abierta), 1);
  return (
    <article className="metricas-panel" aria-labelledby="metricas-demanda">
      <header className="metricas-encabezado">
        <h3 id="metricas-demanda">Demanda en mercado vs tu cobertura</h3>
        <span className="metricas-leyenda">
          <i data-tono="ok" /> Atiendes <i data-tono="info" /> Demanda visible
          {ordenadas.some((f) => f.sin_atender) ? (
            <>
              {" "}
              <i data-tono="critico" /> Fuera de perfil
            </>
          ) : null}
        </span>
      </header>
      {ordenadas.length === 0 ? (
        <p className="metricas-vacio">Sin demanda abierta que coincida con tu mercado.</p>
      ) : (
        <ul className="metricas-pozo metricas-barras">
          {ordenadas.map((fila, i) => (
            <li key={`${fila.intencion}:${fila.codigo}`}>
              <div className="metricas-barra-btn metricas-barra-estatica" data-slot="metricas-barra">
                <span className="metricas-barra-etiq">
                  {fila.etiqueta}
                  <em>
                    {fila.sin_atender ? "Demanda que no atiendes" : fila.atiende ? "En tu perfil" : ""}
                  </em>
                </span>
                <span className="metricas-pistas" aria-hidden>
                  <span className="metricas-pista">
                    <span
                      data-tono={fila.sin_atender ? "critico" : fila.atiende ? "ok" : TONOS[i % TONOS.length]}
                      style={{ width: `${fila.atiende ? 100 : 12}%` }}
                    />
                  </span>
                  <span className="metricas-pista metricas-pista-fina">
                    <span data-tono="info" style={{ width: `${(fila.demanda_abierta / maxDemanda) * 100}%` }} />
                  </span>
                </span>
                <span className="metricas-barra-meta">
                  {entero.format(fila.demanda_abierta)} en mercado · {fila.atiende ? "Sí atiendes" : "No atiendes"}
                </span>
              </div>
            </li>
          ))}
        </ul>
      )}
    </article>
  );
}

function TarjetasResumen({ kpis }: { kpis: KpisTableroProveedor }) {
  const promedio =
    kpis.promedio_calificacion != null ? decimal.format(kpis.promedio_calificacion) : "—";
  const tarjetas = [
    { etiqueta: "Mercado visible", valor: kpis.mercado_visible },
    { etiqueta: "Por cotizar", valor: kpis.pendientes_sin_cotizar, tono: kpis.pendientes_sin_cotizar > 0 ? "alerta" : undefined },
    { etiqueta: "Cotiz. en espera", valor: kpis.cotizaciones_en_espera },
    { etiqueta: "Trabajos activos", valor: kpis.servicios_activos },
    { etiqueta: "Calificación", valor: promedio, texto: true as const },
    { etiqueta: "Reclamaciones", valor: kpis.reclamaciones_abiertas, tono: kpis.reclamaciones_abiertas > 0 ? "alerta" : undefined },
  ];
  return (
    <div className="metricas metricas-resumen-proveedor">
      {tarjetas.map((t) => (
        <article key={t.etiqueta} className="metrica" data-tono={t.tono}>
          <span>{t.etiqueta}</span>
          <strong>{"texto" in t && t.texto ? t.valor : entero.format(t.valor as number)}</strong>
        </article>
      ))}
    </div>
  );
}

export function MetricasProveedor() {
  const [tablero, setTablero] = useState<TableroProveedorOut | null>(null);
  const [error, setError] = useState("");
  const [cargando, setCargando] = useState(true);

  const recargar = useCallback(async () => {
    const panel = await obtenerTableroProveedor();
    setTablero(panel);
    setError("");
  }, []);

  useEffect(() => {
    void recargar()
      .catch((causa) => {
        setError(causa instanceof Error ? causa.message : "No se pudieron cargar las métricas");
      })
      .finally(() => setCargando(false));
  }, [recargar]);

  const kpis = tablero?.kpis ?? null;

  return (
    <VistaLista titulo="Métricas" className="vista-metricas">
      <BarraLista onActualizar={recargar} />
      {error ? <AvisoLista tono="error">{error}</AvisoLista> : null}
      <ListaScroll>
        {cargando ? (
          <EstadoLista variante="carga">Cargando métricas</EstadoLista>
        ) : kpis ? (
          <div className="metricas-cuerpo">
            <section className="metricas-zona" aria-labelledby="metricas-resumen">
              <header className="metricas-zona-cab">
                <h2 id="metricas-resumen">Tu operación</h2>
                {kpis.en_riesgo ? (
                  <span className="metricas-alerta-perfil">Perfil en riesgo (2 marcas)</span>
                ) : kpis.bloqueado ? (
                  <span className="metricas-alerta-perfil">Perfil bloqueado</span>
                ) : null}
              </header>
              <TarjetasResumen kpis={kpis} />
            </section>

            <section className="metricas-zona" aria-labelledby="metricas-desglose">
              <header className="metricas-zona-cab">
                <h2 id="metricas-desglose">Cobertura y demanda</h2>
              </header>
              <BarrasDemanda filas={tablero?.cobertura_pares ?? []} />
            </section>

            <section className="metricas-zona" aria-labelledby="metricas-operacion">
              <header className="metricas-zona-cab">
                <h2 id="metricas-operacion">Detalle</h2>
              </header>
              <div className="metricas-rejilla metricas-rejilla-3">
                <BarrasFlujo
                  titulo="Solicitudes y plazos"
                  items={[
                    { etiqueta: "Aceptadas (sin cotizar)", valor: kpis.participaciones_aceptadas_abiertas, tono: "acento" },
                    {
                      etiqueta: "Plazo por vencer ≤ 6 h",
                      valor: kpis.participaciones_por_vencer_6h,
                      tono: kpis.participaciones_por_vencer_6h > 0 ? "critico" : "medio",
                    },
                    { etiqueta: "Denegadas", valor: kpis.participaciones_rechazadas, tono: "alto" },
                    { etiqueta: "Vencidas (24 h)", valor: kpis.participaciones_vencidas, tono: "critico" },
                    { etiqueta: "Retiradas", valor: kpis.participaciones_retiradas, tono: "medio" },
                  ]}
                />
                <BarrasFlujo
                  titulo="Cotizaciones"
                  items={[
                    { etiqueta: "Enviadas (activas)", valor: kpis.cotizaciones_enviadas_activas, tono: "info" },
                    { etiqueta: "Esperando al cliente", valor: kpis.cotizaciones_en_espera, tono: "acento" },
                    { etiqueta: "Aceptadas", valor: kpis.cotizaciones_aceptadas, tono: "ok" },
                    { etiqueta: "Rechazadas", valor: kpis.cotizaciones_rechazadas, tono: "alto" },
                    { etiqueta: "Descartadas", valor: kpis.cotizaciones_descartadas, tono: "medio" },
                  ]}
                />
                <BarrasFlujo
                  titulo="Trabajos y confianza"
                  items={[
                    { etiqueta: "En curso", valor: kpis.servicios_en_curso, tono: "acento" },
                    { etiqueta: "Sin técnico", valor: kpis.servicios_sin_tecnico, tono: "critico" },
                    { etiqueta: "Por informe", valor: kpis.servicios_pendiente_historial, tono: "medio" },
                    { etiqueta: "Cerrados", valor: kpis.servicios_cerrados, tono: "ok" },
                    { etiqueta: "Cancelados", valor: kpis.servicios_cancelados, tono: "alto" },
                    {
                      etiqueta: "Calificaciones manuales",
                      valor: kpis.calificaciones_manuales,
                      extra:
                        kpis.promedio_calificacion != null
                          ? `Promedio ${decimal.format(kpis.promedio_calificacion)}`
                          : undefined,
                      tono: "ok",
                    },
                    { etiqueta: "Calific. bajas (<2)", valor: kpis.calificaciones_bajas, tono: "critico" },
                    { etiqueta: "Reclamaciones totales", valor: kpis.reclamaciones_totales, tono: "alto" },
                    { etiqueta: "Marcas de perfil", valor: kpis.marcas_totales, tono: "critico" },
                  ]}
                />
              </div>
            </section>
          </div>
        ) : (
          <EstadoLista variante="vacio">Sin datos de métricas</EstadoLista>
        )}
      </ListaScroll>
    </VistaLista>
  );
}