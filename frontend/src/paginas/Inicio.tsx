import { useEffect, useMemo, useState } from "react";
import { Navigate } from "react-router-dom";
import {
  historialPropio,
  etiquetaIntencion,
  mercadoProveedor,
  servicioEstaActivo,
  type HistorialItem,
  type Solicitud,
} from "../api";
import { useAdminTopbarAcciones, useAdminTopbarSubtitulo, useAdminTopbarTitulo } from "../admin/AdminTopbar";
import { lugarDe } from "../herramientas";
import { useSesion } from "../sesion";
import { esPendienteInforme, tituloEstado } from "../utilidades/formato";
import { TableroCliente } from "./cliente/TableroCliente";
import { TableroAdmin } from "./TableroAdmin";
import { BarraScroll } from "../components/BarraScroll";
import { BarrasInicio } from "./GraficasInicio";
import { Button } from "@/components/ui/button";

export function Inicio() {
  const { usuario, listo } = useSesion();
  if (!listo) return <p className="ayuda">Cargando…</p>;
  if (!usuario) return <Navigate to="/" replace />;

  const lugar = lugarDe(usuario);
  const ahora = new Date();

  if (lugar === "administrador") return <TableroAdmin />;
  if (lugar === "cliente") return <TableroCliente />;

  return <TableroRol lugar={lugar} nombre={usuario.nombre} fecha={ahora} />;
}

function TableroRol({ lugar, nombre, fecha }: { lugar: "administrativo" | "tecnico"; nombre: string; fecha: Date }) {
  const [mercado, setMercado] = useState<Solicitud[]>([]);
  const [historial, setHistorial] = useState<HistorialItem[]>([]);
  const [cargando, setCargando] = useState(true);

  useEffect(() => {
    async function cargar() {
      setHistorial(await historialPropio());
      if (lugar !== "tecnico") {
        setMercado((await mercadoProveedor()).solicitudes);
      } else {
        setMercado([]);
      }
    }
    cargar()
      .catch(() => undefined)
      .finally(() => setCargando(false));
  }, [lugar]);

  const servicios = historial.filter((h) => servicioEstaActivo(h.estado));
  const mercadoCount = mercado.length;
  const activos = servicios.length;
  const porInforme = servicios.filter((s) => esPendienteInforme(s.estado)).length;

  const categorias = useMemo(() => {
    const mapa = new Map<string, number>();
    for (const s of mercado) {
      const nombreCat = s.intencion ? etiquetaIntencion(s.intencion) : "Sin tipo";
      mapa.set(nombreCat, (mapa.get(nombreCat) ?? 0) + 1);
    }
    return [...mapa.entries()]
      .map(([etiqueta, valor]) => ({ etiqueta, valor }))
      .sort((a, b) => b.valor - a.valor)
      .slice(0, 6);
  }, [mercado]);

  const metricas: { etiqueta: string; valor: number; tono?: "alerta" }[] =
    lugar === "tecnico"
      ? [
          { etiqueta: "Trabajos activos", valor: activos },
          { etiqueta: "En curso", valor: servicios.filter((s) => s.estado === "en_curso").length },
          { etiqueta: "Por informe", valor: porInforme, tono: porInforme > 0 ? "alerta" : undefined },
        ]
      : [
          { etiqueta: "Mercado visible", valor: mercadoCount },
          { etiqueta: "Trabajos activos", valor: activos },
          { etiqueta: "En curso", valor: servicios.filter((s) => s.estado === "en_curso").length },
          { etiqueta: "Por informe", valor: porInforme, tono: porInforme > 0 ? "alerta" : undefined },
        ];

<<<<<<< HEAD
=======
  const enlaceRapido = lugar === "tecnico" ? "/proveedor/trabajos" : "/proveedor/solicitudes";
  const etiquetaCta = lugar === "tecnico" ? "Ir a trabajos" : "Ver mercado";
  const colaMercado = mercado.slice(0, 6);
  const colaInforme = historial.filter((h) => esPendienteInforme(h.estado)).slice(0, 6);

>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
  const tituloTopbar = `${saludo(fecha)}, ${nombre}`;
  const accionesTopbar = useMemo(
    () => (
      <Button asChild size="sm">
        <Link to={enlaceRapido}>{etiquetaCta}</Link>
      </Button>
    ),
    [enlaceRapido, etiquetaCta],
  );
  useAdminTopbarTitulo(tituloTopbar);
  useAdminTopbarSubtitulo(
    lugar === "tecnico"
      ? "Cierra informes y sigue los trabajos que te asignaron."
      : "Prioriza el mercado y los trabajos que esperan cotización o informe.",
  );
  useAdminTopbarAcciones(accionesTopbar);

  return (
    <section className="hub-page tablero">
      <BarraScroll>
      <div className="metricas">
        {metricas.map((m) => (
          <article key={m.etiqueta} className="metrica" data-tono={m.tono}>
            <span>{m.etiqueta}</span>
            <strong>{cargando ? "—" : m.valor}</strong>
          </article>
        ))}
      </div>
<<<<<<< HEAD
=======
      <div className="tablero-cuerpo">
        <div className="tablero-columna-principal">
          <ColaOperativa
            titulo={lugar === "tecnico" ? "Trabajos a la mano" : "Mercado para cotizar"}
            enlace={enlaceRapido}
            enlaceTexto={etiquetaCta}
            vacio={
              lugar === "tecnico"
                ? "No hay trabajos que requieran tu acción ahora."
                : "No hay solicitudes abiertas en el mercado."
            }
            filas={
              lugar === "tecnico"
                ? servicios.slice(0, 6).map((h) => ({
                    key: h.servicio_id,
                    to: `/proveedor/trabajos/solicitudes/${h.solicitud_id}`,
                    titulo: h.titulo,
                    meta: [h.cliente, tituloEstado(h.estado)].filter(Boolean).join(" · "),
                  }))
                : colaMercado.map((s) => ({
                    key: s.id,
                    to: "/proveedor/solicitudes",
                    titulo: s.titulo,
                    meta: [
                      s.intencion ? etiquetaIntencion(s.intencion) : "",
                      s.ubicacion?.colonia,
                    ]
                      .filter(Boolean)
                      .join(" · "),
                  }))
            }
          />
          <ColaOperativa
            titulo="Pendiente de informe"
            enlace="/proveedor/trabajos"
            enlaceTexto="Trabajos"
            vacio="Ningún trabajo espera informe."
            filas={colaInforme.map((h) => ({
              key: h.servicio_id,
              to: `/proveedor/trabajos/solicitudes/${h.solicitud_id}`,
              titulo: h.titulo,
              meta: tituloEstado(h.estado),
            }))}
          />
        </div>
        {lugar !== "tecnico" ? (
          <aside className="tablero-lateral">
            <BarrasInicio
              titulo="Demanda del mercado"
              descripcion="Solicitudes abiertas por tipo de trabajo"
              datos={categorias}
              vacio="No hay solicitudes abiertas en el mercado."
            />
          </aside>
        ) : null}
      </div>
      </BarraScroll>
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
    </section>
  );
}

function ColaOperativa({
  titulo,
  enlace,
  enlaceTexto,
  vacio,
  filas,
}: {
  titulo: string;
  enlace: string;
  enlaceTexto: string;
  vacio: string;
  filas: { key: string; to: string; titulo: string; meta: string }[];
}) {
  return (
    <article className="panel-dash">
      <header className="tablero-cola-cab">
        <h2>{titulo}</h2>
        <Link to={enlace}>{enlaceTexto} →</Link>
      </header>
      {filas.length === 0 ? (
        <p className="tablero-cola-vacio">{vacio}</p>
      ) : (
        <ul className="tablero-cola">
          {filas.map((fila) => (
            <li key={fila.key}>
              <Link to={fila.to}>
                <strong>{fila.titulo}</strong>
                <span>{fila.meta}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </article>
  );
}

function saludo(fecha: Date): string {
  const hora = fecha.getHours();
  if (hora < 12) return "Buenos días";
  if (hora < 19) return "Buenas tardes";
  return "Buenas noches";
}
