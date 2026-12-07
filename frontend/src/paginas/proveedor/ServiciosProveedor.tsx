import { Fragment, useCallback, useEffect, useMemo, useState, type ReactNode } from "react";
import { Link, Navigate, useLocation, useNavigate, useParams } from "react-router-dom";
import {
  historialPropio,
  porCotizarProveedor,
  type HistorialItem,
  type Solicitud,
  servicioEstaActivo,
} from "../../api";
import { useSesion } from "../../sesion";
import {
  dineroMxn,
  plazoRestante,
  proximoPasoServicio,
  tituloEstado,
} from "../../utilidades/formato";
import { recortar, tonoEstadoServicio } from "../flujo/servicio-ui";
import {
  AccionesFila,
  AvisoLista,
  BarraLista,
  BotonTexto,
  CeldaFecha,
  CeldaPrincipal,
  EstadoLista,
  FiltroLista,
  FilaGrupo,
  FilaLista,
  ListaScroll,
  Pastilla,
  PieLista,
  TablaLista,
  VistaLista,
  type ColumnaLista,
} from "../../vista-lista/VistaLista";
import { coincideBusqueda, marcaTiempo, ordenarPor, useOrden } from "../../vista-lista/orden";
import { DialogCotizar } from "./DialogCotizar";
import { lugarDe } from "../../herramientas";
import { RedirigirServicioACasoProveedor } from "../cliente/DetalleSolicitudCliente";

type ColServicio = "servicio" | "estado" | "costo" | "creado";

type ColServicioAccion = ColServicio | "accion";

const COLUMNAS: ColumnaLista<ColServicio>[] = [
  { id: "estado", etiqueta: "Estado", ancho: "18%" },
  { id: "servicio", etiqueta: "Servicio", ancho: "40%" },
  { id: "costo", etiqueta: "Costo", ancho: "18%", alinear: "derecha", ocultaMovil: true },
  { id: "creado", etiqueta: "Creado", ancho: "24%", alinear: "derecha", ocultaMovil: true },
];

const COLUMNAS_CAMPO: ColumnaLista<ColServicio>[] = [
  { id: "estado", etiqueta: "Estado", ancho: "22%" },
  { id: "servicio", etiqueta: "Trabajo", ancho: "50%" },
  { id: "creado", etiqueta: "Creado", ancho: "28%", alinear: "derecha", ocultaMovil: true },
];

const COLUMNAS_CON_ACCION: ColumnaLista<ColServicioAccion>[] = [
  { id: "estado", etiqueta: "Estado", ancho: "16%" },
  { id: "servicio", etiqueta: "Servicio", ancho: "34%" },
  { id: "costo", etiqueta: "Costo", ancho: "14%", alinear: "derecha", ocultaMovil: true },
  { id: "creado", etiqueta: "Creado", ancho: "18%", alinear: "derecha", ocultaMovil: true },
  { id: "accion", etiqueta: "Acción", ancho: "18%", ordenable: false },
];

type FilaServicio = {
  clave: string;
  titulo: string;
  estado: string;
  costo_mxn: string | null;
  creado_en: string | null;
  meta?: string;
  cliente?: string | null;
  tecnico?: string | null;
  historial?: HistorialItem;
  solicitud?: Solicitud;
};

export function ServiciosProveedor() {
  const { usuario } = useSesion();
  const { servicioId } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const [items, setItems] = useState<HistorialItem[]>([]);
  const [pendientes, setPendientes] = useState<Solicitud[]>([]);
  const [error, setError] = useState("");
  const [aviso, setAviso] = useState("");
  const [cargando, setCargando] = useState(true);
  const [cotizar, setCotizar] = useState<Solicitud | null>(null);

  const esTecnico = usuario ? lugarDe(usuario) === "tecnico" : false;

  const recargar = useCallback(async () => {
    try {
      setItems(await historialPropio());
      if (esTecnico) {
        setPendientes([]);
      } else {
        setPendientes(await porCotizarProveedor());
      }
      setError("");
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo cargar");
    }
  }, [esTecnico]);

  useEffect(() => {
    void recargar().finally(() => setCargando(false));
  }, [recargar]);

  useEffect(() => {
    const cotizarId = (location.state as { cotizarId?: string } | null)?.cotizarId;
    if (!cotizarId || pendientes.length === 0) return;
    const destino = pendientes.find(
      (s) => s.id === cotizarId && s.participacion_estado !== "cotizada",
    );
    if (destino) setCotizar(destino);
    navigate("/proveedor/trabajos", { replace: true, state: {} });
  }, [location.state, pendientes, navigate]);

  if (servicioId) {
    return <RedirigirServicioACasoProveedor />;
  }

  return (
    <>
      <TablaServicios
        titulo="Trabajos"
        descripcion={
          esTecnico
            ? "Trabajos asignados a ti, con el historial al final. Abre uno para ver el expediente y avanzar en campo."
            : "Cotiza lo aceptado, sigue el trabajo en curso y consulta el historial al final."
        }
        idFiltro="filtro-estado-trabajos"
        items={items}
        pendientes={pendientes}
        cargando={cargando}
        error={error}
        aviso={aviso}
        onActualizar={recargar}
        vacio={
          esTecnico ? (
            "Sin trabajos asignados ni historial."
          ) : (
            <>
              Sin cotizaciones, servicios ni historial.{" "}
              <Link to="/proveedor/solicitudes">Ver mercado</Link>
            </>
          )
        }
        onAbrir={(item) => navigate(`/proveedor/trabajos/solicitudes/${item.solicitud_id}`)}
        onAbrirSolicitud={(s) => navigate(`/proveedor/trabajos/solicitudes/${s.id}`)}
        onCotizar={setCotizar}
        ocultarCosto={esTecnico}
      />
      {cotizar ? (
        <DialogCotizar
          solicitud={cotizar}
          onCerrar={() => setCotizar(null)}
          onEnviada={async () => {
            setCotizar(null);
            setAviso("Cotización enviada.");
            await recargar();
          }}
        />
      ) : null}
    </>
  );
}

export function RedirigirHistorialATrabajo() {
  const { servicioId } = useParams();
  return <Navigate to={servicioId ? `/proveedor/trabajos/${servicioId}` : "/proveedor/trabajos"} replace />;
}

function TablaServicios({
  titulo,
  descripcion,
  idFiltro,
  items,
  pendientes = [],
  cargando,
  error,
  aviso,
  onActualizar,
  vacio,
  onAbrir,
  onAbrirSolicitud,
  onCotizar,
  ocultarCosto = false,
}: {
  titulo: string;
  descripcion: string;
  idFiltro: string;
  items: HistorialItem[];
  pendientes?: Solicitud[];
  cargando: boolean;
  error: string;
  aviso?: string;
  onActualizar: () => Promise<unknown>;
  vacio: ReactNode;
  onAbrir?: (item: HistorialItem) => void;
  onAbrirSolicitud?: (solicitud: Solicitud) => void;
  onCotizar?: (solicitud: Solicitud) => void;
  ocultarCosto?: boolean;
}) {
  const [busqueda, setBusqueda] = useState("");
  const [estado, setEstado] = useState("todos");
  const orden = useOrden<ColServicioAccion>(
    "creado",
    "desc",
    ocultarCosto ? ["creado"] : ["creado", "costo"],
  );

  const filas = useMemo<FilaServicio[]>(
    () => [
      ...pendientes.map((s) => ({
        clave: `cotizar-${s.id}`,
        titulo: s.titulo,
        estado: s.participacion_estado === "cotizada" ? "cotizada" : "por_cotizar",
        costo_mxn: s.costo_mxn ?? null,
        creado_en: s.aceptada_en ?? s.creado_en,
        meta: metaPendiente(s),
        solicitud: s,
      })),
      ...items.map((i) => ({
        clave: i.servicio_id,
        titulo: i.titulo,
        estado: i.estado,
        costo_mxn: i.costo_mxn,
        creado_en: i.creado_en,
        meta: metaActivo(i),
        cliente: i.cliente,
        tecnico: i.tecnico,
        historial: i,
      })),
    ],
    [pendientes, items],
  );
  const conAccion = Boolean(onCotizar) && filas.some((i) => i.estado === "por_cotizar");
  const columnas = ocultarCosto
    ? COLUMNAS_CAMPO
    : conAccion
      ? COLUMNAS_CON_ACCION
      : COLUMNAS;

  const estados = useMemo(
    () => [
      { valor: "todos", etiqueta: "Todos" },
      ...[...new Set(filas.map((i) => i.estado))]
        .sort((a, b) => a.localeCompare(b, "es"))
        .map((e) => ({ valor: e, etiqueta: tituloEstado(e) })),
    ],
    [filas],
  );

  const visibles = useMemo(() => {
    const filtradas = ordenarPor(
      filas.filter(
        (i) =>
          (estado === "todos" || i.estado === estado) &&
          coincideBusqueda(
            busqueda,
            i.titulo,
            i.estado,
            tituloEstado(i.estado),
            ...(ocultarCosto ? [] : [i.costo_mxn]),
            i.meta,
            i.cliente,
          ),
      ),
      orden,
      {
        servicio: (i) => i.titulo,
        estado: (i) => i.estado,
        costo: (i) => (i.costo_mxn == null || i.costo_mxn === "" ? null : Number(i.costo_mxn)),
        creado: (i) => marcaTiempo(i.creado_en),
        accion: () => "",
      },
    );
    return agruparFilas(filtradas);
  }, [filas, estado, busqueda, orden, ocultarCosto]);

  function restablecer() {
    setBusqueda("");
    setEstado("todos");
  }

  return (
    <VistaLista titulo={titulo} descripcion={descripcion}>
      <BarraLista
        busqueda={busqueda}
        onBusqueda={setBusqueda}
        placeholder="Buscar servicio, cliente o estado"
        onActualizar={onActualizar}
      >
        <FiltroLista
          id={idFiltro}
          etiqueta="Estado"
          valor={estado}
          opciones={estados}
          onCambio={setEstado}
        />
      </BarraLista>
      {error ? <AvisoLista tono="error">{error}</AvisoLista> : null}
      {!error && aviso ? <AvisoLista tono="ok">{aviso}</AvisoLista> : null}
      <ListaScroll>
        {cargando ? (
          <EstadoLista variante="carga">Cargando servicios</EstadoLista>
        ) : visibles.length === 0 ? (
          filas.length === 0 ? (
            <EstadoLista variante="vacio" titulo="Nada en esta cola">
              {vacio}
            </EstadoLista>
          ) : (
            <EstadoLista variante="filtro" titulo="Nada coincide" onRestablecer={restablecer}>
              {busqueda.trim()
                ? `Ningún servicio coincide con «${busqueda.trim()}».`
                : "Ningún servicio está en este filtro."}
            </EstadoLista>
          )
        ) : (
          <TablaLista columnas={columnas} orden={orden}>
            {visibles.map((i) => (
              <Fragment key={i.clave}>
                {i.grupo ? <FilaGrupo columnas={columnas.length}>{i.grupo}</FilaGrupo> : null}
                <FilaLista
                  onAbrir={
                    i.solicitud && onAbrirSolicitud
                      ? () => onAbrirSolicitud(i.solicitud!)
                      : i.historial && onAbrir
                        ? () => onAbrir(i.historial!)
                        : undefined
                  }
                >
                  <td>
                    <Pastilla tono={tonoEstadoServicio(i.estado)}>{tituloEstado(i.estado)}</Pastilla>
                  </td>
                  <td>
                    <CeldaPrincipal
                      titulo={i.titulo}
                      meta={i.meta}
                      avatar={i.cliente ? { nombre: i.cliente } : undefined}
                    />
                  </td>
                  {ocultarCosto ? null : (
                    <td className="vl-derecha vl-col-movil-oculta">{dineroMxn(i.costo_mxn)}</td>
                  )}
                  <td className="vl-derecha vl-col-movil-oculta"><CeldaFecha iso={i.creado_en} /></td>
                  {conAccion ? (
                    <td className="vl-col-acciones">
                      {i.solicitud && onCotizar && i.estado === "por_cotizar" ? (
                        <AccionesFila>
                          <BotonTexto onClick={() => onCotizar(i.solicitud!)}>Cotizar</BotonTexto>
                        </AccionesFila>
                      ) : null}
                    </td>
                  ) : null}
                </FilaLista>
              </Fragment>
            ))}
          </TablaLista>
        )}
      </ListaScroll>
      {!cargando && filas.length > 0 ? <PieLista>{visibles.length} en esta vista</PieLista> : null}
    </VistaLista>
  );
}

function metaPendiente(s: Solicitud): string {
  if (s.participacion_estado === "cotizada") return "Esperando al cliente";
  return `Cotizar · ${plazoRestante(s.aceptada_en)}`;
}

function metaActivo(item: HistorialItem): string {
  if (!servicioEstaActivo(item.estado)) {
    return [item.cliente, item.informe?.descripcion ? recortar(item.informe.descripcion) : undefined]
      .filter(Boolean)
      .join(" · ");
  }
  const paso = proximoPasoServicio(item.estado, { tecnico: item.tecnico, lado: "proveedor" });
  return [item.cliente, paso].filter(Boolean).join(" · ");
}

const ORDEN_GRUPOS = ["Por cotizar", "En espera del cliente", "En curso", "Historial"] as const;

function grupoDe(estado: string): (typeof ORDEN_GRUPOS)[number] {
  if (estado === "por_cotizar") return "Por cotizar";
  if (estado === "cotizada") return "En espera del cliente";
  if (!servicioEstaActivo(estado)) return "Historial";
  return "En curso";
}

function agruparFilas(filas: FilaServicio[]): (FilaServicio & { grupo?: string })[] {
  const porGrupo = new Map<(typeof ORDEN_GRUPOS)[number], FilaServicio[]>();
  for (const fila of filas) {
    const grupo = grupoDe(fila.estado);
    const lista = porGrupo.get(grupo) ?? [];
    lista.push(fila);
    porGrupo.set(grupo, lista);
  }
  const ordenadas = ORDEN_GRUPOS.flatMap((grupo) => porGrupo.get(grupo) ?? []);
  let grupoActual = "";
  return ordenadas.map((fila) => {
    const grupo = grupoDe(fila.estado);
    const cabecera = grupo !== grupoActual ? grupo : undefined;
    grupoActual = grupo;
    return cabecera ? { ...fila, grupo: cabecera } : fila;
  });
}
