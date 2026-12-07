import { type FormEvent, type ReactNode, useCallback, useEffect, useMemo, useRef, useState } from "react";
import { PlusIcon } from "lucide-react";
import { cn } from "cn";
import { useLocation, useNavigate, useSearchParams } from "react-router-dom";
import {
  altaEquipo,
  historialPropio,
  listarEquipos,
  publicarSolicitud,
  listarSolicitudes,
  INTENCIONES_SOLICITUD,
  TIPOS_EQUIPO,
  esClasificacionPendiente,
  etiquetaIntencion,
  etiquetaRazon,
  razonesDeIntencion,
  type EquipoComputo,
  type FotoCaso,
  type HistorialItem,
  type Solicitud,
  servicioEstaActivo,
  servicioEstaCerrado,
} from "../../api";
import { SelectorFotos } from "../flujo/FotosCaso";
import { digitos, texto } from "../../validarAlta";
import { proximoPasoServicio, tituloEstado, tituloEstadoServicio } from "../../utilidades/formato";
import { tonoEstadoServicio } from "../flujo/servicio-ui";
import {
  AvisoLista,
  BarraLista,
  CeldaFecha,
  CeldaPrincipal,
  EstadoLista,
  FiltroLista,
  FilaLista,
  ListaScroll,
  Pastilla,
  PieLista,
  TablaLista,
  VistaLista,
  type ColumnaLista,
} from "../../vista-lista/VistaLista";
import { tonoEstadoSolicitud } from "./estado-tonos";
import { MapaUbicacion, type DireccionMapa, type PuntoMapa } from "./MapaUbicacion";
import { coincideBusqueda, marcaTiempo, ordenarPor, useOrden } from "../../vista-lista/orden";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Checkbox } from "@/components/ui/checkbox";
import { Field, FieldGroup, FieldLabel, FieldLegend, FieldSet } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import "./cliente-lista.css";

const PASOS_PUBLICAR: { id: string; etiqueta: string }[] = [
  { id: "detalle", etiqueta: "Detalle" },
  { id: "equipos", etiqueta: "Equipos" },
  { id: "ubicacion", etiqueta: "Ubicación" },
];

const AYUDA_PUBLICAR = [
  "Primero qué necesitas y el síntoma o encargo. Si no estás seguro, elige «No estoy seguro».",
  "Puedes continuar sin vincular. Sirve si el trabajo es de un aparato concreto.",
  "Marca el punto en el mapa y confirma la dirección.",
];

type ProveedorRehire = { id: string; nombre: string; equipos: string[] };
type ErrorCampo = { campo: string; mensaje: string };

type EtapaCaso = "solicitud" | "servicio" | "historial";
type ColCaso = "caso" | "etapa" | "estado" | "pedido" | "fecha";

type CasoCliente = {
  clave: string;
  etapa: EtapaCaso;
  titulo: string;
  meta: string;
  estado: string;
  pedido: string;
  fecha: string | null;
  abrir: string;
  solicitud: Solicitud | null;
  servicio: HistorialItem | null;
};

const COLUMNAS: ColumnaLista<ColCaso>[] = [
  { id: "caso", etiqueta: "Caso", ancho: "38%" },
  { id: "etapa", etiqueta: "Etapa", ancho: "14%" },
  { id: "estado", etiqueta: "Estado", ancho: "16%" },
  { id: "pedido", etiqueta: "Pedido", ancho: "18%" },
  { id: "fecha", etiqueta: "Fecha", ancho: "14%", alinear: "derecha", ocultaMovil: true },
];

const OPCIONES_ETAPA: { valor: EtapaCaso | "todas"; etiqueta: string }[] = [
  { valor: "todas", etiqueta: "Todas" },
  { valor: "solicitud", etiqueta: "Solicitud" },
  { valor: "servicio", etiqueta: "Servicio" },
  { valor: "historial", etiqueta: "Historial" },
];

function etapaDeParam(valor: string | null): EtapaCaso | "todas" {
  if (valor === "solicitud" || valor === "servicio" || valor === "historial") return valor;
  return "todas";
}

function etiquetaEtapa(etapa: EtapaCaso): string {
  if (etapa === "solicitud") return "Solicitud";
  if (etapa === "servicio") return "Servicio";
  return "Historial";
}

export function SolicitudesCliente() {
  const navigate = useNavigate();
  const location = useLocation();
  const [params, setParams] = useSearchParams();
  const [solicitudes, setSolicitudes] = useState<Solicitud[]>([]);
  const [historial, setHistorial] = useState<HistorialItem[]>([]);
  const [proveedoresCerrados, setProveedoresCerrados] = useState<ProveedorRehire[]>([]);
  const [avisoCobertura, setAvisoCobertura] = useState("");
  const rehire = (location.state ?? null) as {
    publicar?: boolean;
    dirigida?: string;
    equipos?: string[];
  } | null;
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState("");
  const [busqueda, setBusqueda] = useState("");
  const [filtroEstado, setFiltroEstado] = useState("todas");
  const [publicar, setPublicar] = useState(Boolean(rehire?.publicar));
  const [dirigida, setDirigida] = useState(rehire?.dirigida ?? "");
  const [equiposDirigidos, setEquiposDirigidos] = useState<string[]>(rehire?.equipos ?? []);
  const filtroEtapa = etapaDeParam(params.get("etapa"));
  const orden = useOrden<ColCaso>("fecha", "desc", ["fecha"]);

  const recargar = useCallback(async () => {
    try {
      const [sol, hist] = await Promise.all([listarSolicitudes(), historialPropio()]);
      setSolicitudes(sol);
      setHistorial(hist);
      const vistos = new Set<string>();
      const recontratacion: ProveedorRehire[] = [];
      for (const h of hist) {
        if (!servicioEstaCerrado(h.estado) || !h.perfil_proveedor_id) continue;
        if (vistos.has(h.perfil_proveedor_id)) continue;
        vistos.add(h.perfil_proveedor_id);
        recontratacion.push({
          id: h.perfil_proveedor_id,
          nombre: h.proveedor?.trim() || h.titulo,
          equipos: (h.equipos ?? []).filter((eq) => eq.estado === "activo").map((eq) => eq.id),
        });
      }
      setProveedoresCerrados(recontratacion);
      setError("");
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo cargar");
    }
  }, []);

  useEffect(() => {
    void recargar().finally(() => setCargando(false));
  }, [recargar]);

  const casos = useMemo(() => armarCasos(solicitudes, historial), [solicitudes, historial]);

  const opcionesEstado = useMemo(
    () => opcionesConPresentes(casos.map((c) => c.estado), filtroEstado, tituloEstado),
    [casos, filtroEstado],
  );
  const visibles = useMemo(
    () =>
      ordenarPor(
        casos.filter(
          (c) =>
            (filtroEtapa === "todas" || c.etapa === filtroEtapa) &&
            (filtroEstado === "todas" || c.estado === filtroEstado) &&
            coincideBusqueda(
              busqueda,
              c.titulo,
              c.meta,
              c.pedido,
              c.estado,
              tituloEstado(c.estado),
              c.etapa === "solicitud" ? "" : tituloEstadoServicio(c.estado, c.servicio?.tecnico),
              etiquetaEtapa(c.etapa),
            ),
        ),
        orden,
        {
          caso: (c) => c.titulo,
          etapa: (c) => etiquetaEtapa(c.etapa),
          estado: (c) => c.estado,
          fecha: (c) => marcaTiempo(c.fecha),
          pedido: (c) => c.pedido,
        },
      ),
    [casos, filtroEtapa, filtroEstado, busqueda, orden],
  );

  function setFiltroEtapa(valor: string) {
    const next = new URLSearchParams(params);
    if (valor === "todas") next.delete("etapa");
    else next.set("etapa", valor);
    setParams(next, { replace: true });
  }

  function abrirPublicar(nuevaDirigida = "", equipos: string[] = []) {
    setDirigida(nuevaDirigida);
    setEquiposDirigidos(equipos);
    setPublicar(true);
  }

  const acciones = useMemo(
    () => (
      <Button type="button" size="sm" onClick={() => abrirPublicar()}>
        <PlusIcon data-icon="inline-start" />
        Publicar solicitud
      </Button>
    ),
    [],
  );

  function restablecer() {
    setBusqueda("");
    setFiltroEstado("todas");
    setFiltroEtapa("todas");
  }

  return (
    <>
      <VistaLista
        titulo="Trabajos"
        descripcion="Solicitudes, servicios en curso e historial de lo ya cerrado."
        acciones={acciones}
      >
        {avisoCobertura ? <AvisoLista tono="info">{avisoCobertura}</AvisoLista> : null}
        <BarraLista
          busqueda={busqueda}
          onBusqueda={setBusqueda}
          placeholder="Buscar título o colonia"
          onActualizar={recargar}
        >
          <FiltroLista
            id="filtro-etapa-trabajos-cliente"
            etiqueta="Etapa"
            valor={filtroEtapa}
            opciones={OPCIONES_ETAPA}
            onCambio={setFiltroEtapa}
          />
          <FiltroLista
            id="filtro-estado-solicitudes"
            etiqueta="Estado"
            valor={filtroEstado}
            opciones={opcionesEstado}
            onCambio={setFiltroEstado}
          />
        </BarraLista>
        {error ? <AvisoLista tono="error">{error}</AvisoLista> : null}
        <ListaScroll>
          {cargando ? (
            <EstadoLista variante="carga">Cargando trabajos</EstadoLista>
          ) : visibles.length === 0 ? (
            casos.length === 0 ? (
              <EstadoLista
                variante="vacio"
                titulo="Aún no tienes trabajos"
                accion={
                  <Button type="button" size="sm" onClick={() => abrirPublicar()}>
                    <PlusIcon data-icon="inline-start" />
                    Publicar solicitud
                  </Button>
                }
              >
                Publica el soporte que necesitas. Cuando avances, el servicio y el historial quedan en esta misma lista.
              </EstadoLista>
            ) : (
              <EstadoLista variante="filtro" titulo="Nada coincide" onRestablecer={restablecer}>
                {busqueda.trim()
                  ? `Ningún trabajo coincide con «${busqueda.trim()}».`
                  : "Ningún trabajo está en este filtro."}
              </EstadoLista>
            )
          ) : (
            <TablaLista columnas={COLUMNAS} orden={orden}>
              {visibles.map((caso) => (
                <FilaLista key={caso.clave} onAbrir={() => navigate(caso.abrir)}>
                  <td>
                    <CeldaPrincipal titulo={caso.titulo} meta={caso.meta} />
                  </td>
                  <td>
                    <Pastilla tono={caso.etapa === "servicio" ? "acento" : caso.etapa === "historial" ? "positiva" : "neutra"}>
                      {etiquetaEtapa(caso.etapa)}
                    </Pastilla>
                  </td>
                  <td>
                    <Pastilla tono={caso.etapa === "solicitud" ? tonoEstadoSolicitud(caso.estado) : tonoEstadoServicio(caso.estado)}>
                      {caso.etapa === "solicitud"
                        ? tituloEstado(caso.estado)
                        : tituloEstadoServicio(caso.estado, caso.servicio?.tecnico)}
                    </Pastilla>
                  </td>
                  <td>{caso.pedido || "—"}</td>
                  <td className="vl-derecha vl-col-movil-oculta"><CeldaFecha iso={caso.fecha} /></td>
                </FilaLista>
              ))}
            </TablaLista>
          )}
        </ListaScroll>
        {!cargando && casos.length > 0 ? <PieLista>{visibles.length} en esta vista</PieLista> : null}
      </VistaLista>

      <PublicarSolicitudDialog
        abierto={publicar}
        proveedores={proveedoresCerrados}
        inicialDirigida={dirigida}
        inicialEquipos={equiposDirigidos}
        onCerrar={() => setPublicar(false)}
        onPublicada={async (salida) => {
          setPublicar(false);
          if (salida.sin_cobertura) {
            setAvisoCobertura(
              `Se publicó, pero ahora mismo no hay proveedores que atiendan ${etiquetaIntencion(salida.intencion)} · ${etiquetaRazon(salida.intencion, salida.sintoma)}. Nexora ya lo registró; el admin ve la cobertura.`,
            );
          } else {
            setAvisoCobertura("");
          }
          await recargar();
        }}
      />
    </>
  );
}

function PublicarSolicitudDialog({
  abierto,
  proveedores,
  inicialDirigida,
  inicialEquipos,
  onCerrar,
  onPublicada,
}: {
  abierto: boolean;
  proveedores: ProveedorRehire[];
  inicialDirigida: string;
  inicialEquipos: string[];
  onCerrar: () => void;
  onPublicada: (salida: Solicitud) => Promise<void>;
}) {
  const [errorCampo, setErrorCampo] = useState<ErrorCampo | null>(null);
  const [errorServidor, setErrorServidor] = useState("");
  const [enviando, setEnviando] = useState(false);
  const [paso, setPaso] = useState(0);
  const formRef = useRef<HTMLFormElement>(null);
  const [dirigida, setDirigida] = useState("");
  const [calle, setCalle] = useState("");
  const [colonia, setColonia] = useState("");
  const [ciudad, setCiudad] = useState("Tijuana");
  const [estado, setEstado] = useState("Baja California");
  const [cp, setCp] = useState("");
  const [activos, setActivos] = useState<EquipoComputo[]>([]);
  const [elegidos, setElegidos] = useState<string[]>([]);
  const [nombreNuevo, setNombreNuevo] = useState("");
  const [tipoNuevo, setTipoNuevo] = useState("laptop");
  const [marcaNueva, setMarcaNueva] = useState("");
  const [modeloNuevo, setModeloNuevo] = useState("");
  const [registrando, setRegistrando] = useState(false);
  const [intencion, setIntencion] = useState("");
  const [sintoma, setSintoma] = useState("");
  const [fotos, setFotos] = useState<FotoCaso[]>([]);

  useEffect(() => {
    if (!abierto) {
      setErrorCampo(null);
      setErrorServidor("");
      setEnviando(false);
      setPaso(0);
      setDirigida("");
      setCalle("");
      setColonia("");
      setCiudad("Tijuana");
      setEstado("Baja California");
      setCp("");
      setActivos([]);
      setElegidos([]);
      setNombreNuevo("");
      setTipoNuevo("laptop");
      setMarcaNueva("");
      setModeloNuevo("");
      setRegistrando(false);
      setIntencion("");
      setSintoma("");
      setFotos([]);
      return;
    }
    setDirigida(inicialDirigida);
    setElegidos(inicialEquipos);
    void listarEquipos({ soloActivos: true })
      .then(setActivos)
      .catch((causa) => {
        setErrorServidor(causa instanceof Error ? causa.message : "No se pudieron cargar los equipos");
      });
  }, [abierto, inicialDirigida, inicialEquipos]);

  function aplicarDireccion(_punto: PuntoMapa, direccion: DireccionMapa | null) {
    if (!direccion) return;
    setCalle(direccion.calle);
    setColonia(direccion.colonia);
    setCiudad(direccion.ciudad || "Tijuana");
    setEstado(direccion.estado || "Baja California");
    setCp(direccion.cp.replace(/\D/g, "").slice(0, 5));
  }

  function tocar(campo: string) {
    setErrorCampo((actual) => (actual?.campo === campo ? null : actual));
  }

  function onSiguiente() {
    if (!formRef.current) return;
    const fallo = errorPasoPublicar(paso, formRef.current);
    if (fallo) {
      setErrorCampo(fallo);
      return;
    }
    setErrorCampo(null);
    setErrorServidor("");
    setPaso((actual) => Math.min(actual + 1, PASOS_PUBLICAR.length - 1));
  }

  async function onSubmit(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    if (paso < PASOS_PUBLICAR.length - 1) {
      onSiguiente();
      return;
    }
    const fallo = errorPasoPublicar(paso, evento.currentTarget);
    if (fallo) {
      setErrorCampo(fallo);
      return;
    }
    setErrorCampo(null);
    setErrorServidor("");
    const fd = new FormData(evento.currentTarget);
    if (!intencion) {
      setErrorCampo({ campo: "intencion", mensaje: "Elige qué necesitas." });
      return;
    }
    if (!sintoma) {
      setErrorCampo({ campo: "sintoma", mensaje: mensajeRazon(intencion) });
      return;
    }
    setEnviando(true);
    try {
      const salida = await publicarSolicitud({
        titulo: texto(fd.get("titulo")),
        descripcion: texto(fd.get("descripcion")),
        intencion,
        sintoma,
        clasificacion_pendiente: esClasificacionPendiente(intencion, sintoma),
        dirigida_a_perfil_proveedor_id: dirigida || undefined,
        equipo_ids: elegidos,
        fotos,
        ubicacion: {
          calle_numero: texto(fd.get("calle_numero")),
          colonia: texto(fd.get("colonia")),
          ciudad: texto(fd.get("ciudad")),
          estado: texto(fd.get("estado")),
          codigo_postal: digitos(fd.get("codigo_postal")),
        },
      });
      await onPublicada(salida);
    } catch (causa) {
      setErrorServidor(causa instanceof Error ? causa.message : "No se pudo publicar");
    } finally {
      setEnviando(false);
    }
  }

  return (
    <Dialog open={abierto} onOpenChange={(siguiente) => (!siguiente ? onCerrar() : undefined)}>
      <DialogContent
        className="flex max-h-[min(860px,calc(100svh-2rem))] w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-xl"
        showCloseButton
      >
        <DialogHeader className="gap-1 border-b px-6 py-5">
          <DialogTitle>Nueva solicitud</DialogTitle>
          <DialogDescription>{AYUDA_PUBLICAR[paso]}</DialogDescription>
          <IndicadorPasosPublicar pasos={PASOS_PUBLICAR} actual={paso} />
        </DialogHeader>
        <form
          ref={formRef}
          className="flex min-h-0 flex-1 flex-col"
          noValidate
          onSubmit={(e) => void onSubmit(e)}
        >
          <div className="min-h-0 flex-1 overflow-y-auto px-6 py-5">
            <FieldGroup>
              <SeccionPublicar visible={paso === 0}>
              <Field data-invalid={errorCampo?.campo === "titulo" || undefined}>
                <LabelCampo htmlFor="sol-titulo" campo="titulo" error={errorCampo}>
                  Título
                </LabelCampo>
                <Input
                  id="sol-titulo"
                  name="titulo"
                  maxLength={120}
                  aria-invalid={errorCampo?.campo === "titulo" || undefined}
                  onChange={() => tocar("titulo")}
                />
              </Field>
              <Field data-invalid={errorCampo?.campo === "descripcion" || undefined}>
                <LabelCampo htmlFor="sol-descripcion" campo="descripcion" error={errorCampo}>
                  Descripción
                </LabelCampo>
                <Textarea
                  id="sol-descripcion"
                  name="descripcion"
                  rows={4}
                  aria-invalid={errorCampo?.campo === "descripcion" || undefined}
                  onChange={() => tocar("descripcion")}
                />
              </Field>
              <FieldSet data-invalid={errorCampo?.campo === "intencion" || undefined}>
                <FieldLegend>
                  ¿Qué necesitas?
                  {errorCampo?.campo === "intencion" ? (
                    <span className="font-normal"> · {errorCampo.mensaje}</span>
                  ) : null}
                </FieldLegend>
                <div className="nx-sintomas">
                  {INTENCIONES_SOLICITUD.map((item) => (
                    <label key={item.valor} className="nx-sintoma" data-on={intencion === item.valor ? "true" : "false"}>
                      <input
                        type="radio"
                        name="intencion"
                        value={item.valor}
                        checked={intencion === item.valor}
                        onChange={() => {
                          setIntencion(item.valor);
                          setSintoma("");
                          tocar("intencion");
                        }}
                      />
                      <span>
                        <strong>{item.etiqueta}</strong>
                        <span>{item.texto}</span>
                      </span>
                    </label>
                  ))}
                </div>
              </FieldSet>
              {intencion ? (
                <FieldSet data-invalid={errorCampo?.campo === "sintoma" || undefined}>
                  <FieldLegend>
                    {leyendaRazon(intencion)}
                    {errorCampo?.campo === "sintoma" ? (
                      <span className="font-normal"> · {errorCampo.mensaje}</span>
                    ) : null}
                  </FieldLegend>
                  <div className="nx-sintomas">
                    {razonesDeIntencion(intencion).map((item) => (
                      <label key={item.valor} className="nx-sintoma" data-on={sintoma === item.valor ? "true" : "false"}>
                        <input
                          type="radio"
                          name="sintoma"
                          value={item.valor}
                          checked={sintoma === item.valor}
                          onChange={() => {
                            setSintoma(item.valor);
                            tocar("sintoma");
                          }}
                        />
                        <span>
                          <strong>{item.etiqueta}</strong>
                          <span>{item.ejemplo}</span>
                        </span>
                      </label>
                    ))}
                  </div>
                </FieldSet>
              ) : null}
              {sintoma && esClasificacionPendiente(intencion, sintoma) ? (
                <p className="ayuda">Queda en Soporte técnico y el proveedor ve que la clasificación está pendiente.</p>
              ) : null}
              <SelectorFotos fotos={fotos} onCambio={setFotos} etiqueta="Fotos del problema (hasta 3)" />
              {proveedores.length > 0 ? (
                <Field>
                  <FieldLabel htmlFor="sol-dirigida">Solicitar para (opcional)</FieldLabel>
                  <Select value={dirigida || "__abierto"} onValueChange={(v) => setDirigida(v === "__abierto" ? "" : v)}>
                    <SelectTrigger id="sol-dirigida" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="__abierto">Mercado abierto</SelectItem>
                      {proveedores.map((p) => (
                        <SelectItem key={p.id} value={p.id}>
                          {p.nombre}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </Field>
              ) : null}
              </SeccionPublicar>
              <SeccionPublicar visible={paso === 1}>
              <FieldSet>
                <FieldLegend>Equipos a vincular</FieldLegend>
                <p className="ayuda">
                  Puedes continuar sin vincular. Sirve si el trabajo es de un aparato concreto.
                  {activos.length > 0 ? " Si marcas alguno, al publicar pasa a en mantenimiento." : ""}
                </p>
                {intencion === "asesoria" || intencion === "instalar" ? (
                  <p className="ayuda">No hace falta vincular si aún no hay aparato.</p>
                ) : null}
                {activos.length === 0 ? null : (
                  <ul className="cl-equipos-vincular">
                    {activos.map((eq) => {
                      const marcado = elegidos.includes(eq.id);
                      const tipo = TIPOS_EQUIPO.find((t) => t.valor === eq.tipo)?.etiqueta ?? eq.tipo;
                      return (
                        <li key={eq.id}>
                          <label className="cl-equipo-opcion">
                            <Checkbox
                              checked={marcado}
                              onCheckedChange={(valor) => {
                                const on = valor === true;
                                setElegidos((prev) =>
                                  on ? [...prev, eq.id] : prev.filter((id) => id !== eq.id),
                                );
                              }}
                            />
                            <span>
                              {eq.nombre}
                              {tipo ? ` · ${tipo}` : ""}
                              {eq.marca ? ` · ${eq.marca}` : ""}
                              {eq.modelo ? ` ${eq.modelo}` : ""}
                            </span>
                          </label>
                        </li>
                      );
                    })}
                  </ul>
                )}
                <Field>
                  <FieldLabel htmlFor="sol-nuevo-equipo">Registrar equipo (nace activo)</FieldLabel>
                  <div className="cl-alta-equipo-inline">
                    <Input
                      id="sol-nuevo-equipo"
                      value={nombreNuevo}
                      onChange={(e) => setNombreNuevo(e.target.value)}
                      maxLength={120}
                      placeholder="Ej. Laptop del almacén"
                      autoComplete="off"
                    />
                    <Select value={tipoNuevo} onValueChange={setTipoNuevo}>
                      <SelectTrigger className="w-[9rem]">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {TIPOS_EQUIPO.map((t) => (
                          <SelectItem key={t.valor} value={t.valor}>
                            {t.etiqueta}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <Button
                      type="button"
                      variant="outline"
                      disabled={registrando || !nombreNuevo.trim()}
                      onClick={() => {
                        void (async () => {
                          const nombre = nombreNuevo.trim();
                          if (!nombre) return;
                          setRegistrando(true);
                          setErrorServidor("");
                          try {
                            const creado = await altaEquipo({
                              nombre,
                              tipo: tipoNuevo,
                              marca: marcaNueva.trim() || null,
                              modelo: modeloNuevo.trim() || null,
                            });
                            setActivos((prev) =>
                              [...prev, creado].sort((a, b) => a.nombre.localeCompare(b.nombre, "es")),
                            );
                            setElegidos((prev) => [...prev, creado.id]);
                            setNombreNuevo("");
                            setMarcaNueva("");
                            setModeloNuevo("");
                          } catch (causa) {
                            setErrorServidor(causa instanceof Error ? causa.message : "No se pudo registrar el equipo");
                          } finally {
                            setRegistrando(false);
                          }
                        })();
                      }}
                    >
                      {registrando ? "Registrando…" : "Registrar"}
                    </Button>
                  </div>
                  <div className="grid grid-cols-2 gap-2 mt-2">
                    <Input
                      value={marcaNueva}
                      onChange={(e) => setMarcaNueva(e.target.value)}
                      placeholder="Marca (opcional)"
                      maxLength={80}
                    />
                    <Input
                      value={modeloNuevo}
                      onChange={(e) => setModeloNuevo(e.target.value)}
                      placeholder="Modelo (opcional)"
                      maxLength={80}
                    />
                  </div>
                </Field>
              </FieldSet>
              {errorServidor ? (
                <Alert variant="destructive">
                  <AlertDescription>{errorServidor}</AlertDescription>
                </Alert>
              ) : null}
              </SeccionPublicar>
              <SeccionPublicar visible={paso === 2}>
              <FieldSet>
                <FieldLegend>Ubicación del servicio</FieldLegend>
                <Field>
                  <FieldLabel>Ubicación en el mapa</FieldLabel>
                  <MapaUbicacion activo={paso === 2} onSeleccionar={aplicarDireccion} />
                  <p className="ayuda">
                    Toca cualquier punto o usa “Mi ubicación”. Puedes arrastrar el pin; la dirección se autocompleta y
                    puedes ajustarla.
                  </p>
                </Field>
                <Field data-invalid={errorCampo?.campo === "calle_numero" || undefined}>
                  <LabelCampo htmlFor="sol-calle" campo="calle_numero" error={errorCampo}>
                    Calle y número
                  </LabelCampo>
                  <Input
                    id="sol-calle"
                    name="calle_numero"
                    autoComplete="off"
                    value={calle}
                    aria-invalid={errorCampo?.campo === "calle_numero" || undefined}
                    onChange={(e) => {
                      setCalle(e.target.value);
                      tocar("calle_numero");
                    }}
                  />
                </Field>
                <Field data-invalid={errorCampo?.campo === "colonia" || undefined}>
                  <LabelCampo htmlFor="sol-colonia" campo="colonia" error={errorCampo}>
                    Colonia
                  </LabelCampo>
                  <Input
                    id="sol-colonia"
                    name="colonia"
                    autoComplete="off"
                    value={colonia}
                    aria-invalid={errorCampo?.campo === "colonia" || undefined}
                    onChange={(e) => {
                      setColonia(e.target.value);
                      tocar("colonia");
                    }}
                  />
                </Field>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <Field data-invalid={errorCampo?.campo === "ciudad" || undefined}>
                    <LabelCampo htmlFor="sol-ciudad" campo="ciudad" error={errorCampo}>
                      Ciudad
                    </LabelCampo>
                    <Input
                      id="sol-ciudad"
                      name="ciudad"
                      autoComplete="off"
                      value={ciudad}
                      aria-invalid={errorCampo?.campo === "ciudad" || undefined}
                      onChange={(e) => {
                        setCiudad(e.target.value);
                        tocar("ciudad");
                      }}
                    />
                  </Field>
                  <Field data-invalid={errorCampo?.campo === "estado" || undefined}>
                    <LabelCampo htmlFor="sol-estado" campo="estado" error={errorCampo}>
                      Estado
                    </LabelCampo>
                    <Input
                      id="sol-estado"
                      name="estado"
                      autoComplete="off"
                      value={estado}
                      aria-invalid={errorCampo?.campo === "estado" || undefined}
                      onChange={(e) => {
                        setEstado(e.target.value);
                        tocar("estado");
                      }}
                    />
                  </Field>
                </div>
                <Field data-invalid={errorCampo?.campo === "codigo_postal" || undefined}>
                  <LabelCampo htmlFor="sol-cp" campo="codigo_postal" error={errorCampo}>
                    Código postal
                  </LabelCampo>
                  <Input
                    id="sol-cp"
                    name="codigo_postal"
                    inputMode="numeric"
                    maxLength={5}
                    placeholder="22000"
                    autoComplete="off"
                    value={cp}
                    aria-invalid={errorCampo?.campo === "codigo_postal" || undefined}
                    onChange={(e) => {
                      setCp(e.target.value.replace(/\D/g, "").slice(0, 5));
                      tocar("codigo_postal");
                    }}
                  />
                </Field>
              </FieldSet>
              {errorServidor ? (
                <Alert variant="destructive">
                  <AlertDescription>{errorServidor}</AlertDescription>
                </Alert>
              ) : null}
              </SeccionPublicar>
            </FieldGroup>
          </div>
          <DialogFooter>
            {paso > 0 ? (
              <Button
                type="button"
                variant="ghost"
                onClick={() => {
                  setErrorCampo(null);
                  setErrorServidor("");
                  setPaso((actual) => actual - 1);
                }}
                disabled={enviando}
              >
                Atrás
              </Button>
            ) : (
              <Button type="button" variant="ghost" onClick={onCerrar} disabled={enviando}>
                Cancelar
              </Button>
            )}
            {paso < PASOS_PUBLICAR.length - 1 ? (
              <Button type="button" onClick={onSiguiente}>
                Siguiente
              </Button>
            ) : (
              <Button type="submit" disabled={enviando}>
                {enviando ? "Publicando…" : "Publicar"}
              </Button>
            )}
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function IndicadorPasosPublicar({
  pasos,
  actual,
}: {
  pasos: { id: string; etiqueta: string }[];
  actual: number;
}) {
  return (
    <ol className="mt-3 flex items-center gap-2" aria-label="Pasos de la publicación">
      {pasos.map((paso, indice) => {
        const hecho = indice < actual;
        const activo = indice === actual;
        return (
          <li
            key={paso.id}
            className="flex min-w-0 flex-1 items-center gap-2"
            aria-current={activo ? "step" : undefined}
          >
            <span
              className={cn(
                "flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-medium",
                activo && "bg-primary text-primary-foreground",
                hecho && "bg-primary/15 text-primary",
                !activo && !hecho && "bg-muted text-muted-foreground",
              )}
            >
              {indice + 1}
            </span>
            <span className={cn("truncate text-xs font-medium", activo ? "text-foreground" : "text-muted-foreground")}>
              {paso.etiqueta}
            </span>
            {indice < pasos.length - 1 ? <span className="h-px min-w-4 flex-1 bg-border" aria-hidden /> : null}
          </li>
        );
      })}
    </ol>
  );
}

function SeccionPublicar({ visible, children }: { visible: boolean; children: ReactNode }) {
  return (
    <div hidden={!visible} className={visible ? "flex flex-col gap-4" : undefined}>
      {children}
    </div>
  );
}

function LabelCampo({
  htmlFor,
  campo,
  error,
  children,
}: {
  htmlFor?: string;
  campo: string;
  error: ErrorCampo | null;
  children: ReactNode;
}) {
  return (
    <FieldLabel htmlFor={htmlFor}>
      {children}
      {error?.campo === campo ? <span className="font-normal"> · {error.mensaje}</span> : null}
    </FieldLabel>
  );
}

function errorPasoPublicar(paso: number, formulario: HTMLFormElement): ErrorCampo | null {
  const fd = new FormData(formulario);
  if (paso === 0) {
    if (!texto(fd.get("titulo"))) return { campo: "titulo", mensaje: "Escribe un título" };
    if (!texto(fd.get("descripcion"))) return { campo: "descripcion", mensaje: "Escribe una descripción" };
    const intencionElegida = texto(fd.get("intencion"));
    if (!intencionElegida) return { campo: "intencion", mensaje: "Elige qué necesitas." };
    if (!texto(fd.get("sintoma"))) {
      return { campo: "sintoma", mensaje: mensajeRazon(intencionElegida) };
    }
  }
  if (paso === 2) {
    if (!texto(fd.get("calle_numero"))) return { campo: "calle_numero", mensaje: "Falta la calle y el número" };
    if (!texto(fd.get("colonia"))) return { campo: "colonia", mensaje: "Falta la colonia" };
    if (!texto(fd.get("ciudad"))) return { campo: "ciudad", mensaje: "Falta la ciudad" };
    if (!texto(fd.get("estado"))) return { campo: "estado", mensaje: "Falta el estado" };
    if (digitos(fd.get("codigo_postal")).length !== 5) {
      return { campo: "codigo_postal", mensaje: "El código postal debe tener 5 dígitos" };
    }
  }
  return null;
}

function armarCasos(solicitudes: Solicitud[], historial: HistorialItem[]): CasoCliente[] {
  const conServicio = new Set(historial.map((item) => item.solicitud_id));
  const casos: CasoCliente[] = [];
  for (const solicitud of solicitudes) {
    if (conServicio.has(solicitud.id)) continue;
    const equipos = (solicitud.equipos ?? []).map((eq) => eq.nombre).filter(Boolean);
    casos.push({
      clave: `solicitud:${solicitud.id}`,
      etapa: "solicitud",
      titulo: solicitud.titulo,
      meta: [recortar(solicitud.descripcion), equipos.join(", ")].filter(Boolean).join(" · "),
      estado: solicitud.estado,
      pedido: textoPedido(solicitud.intencion, solicitud.sintoma, solicitud.categoria),
      fecha: solicitud.creado_en,
      abrir: `/cliente/solicitudes/${solicitud.id}`,
      solicitud,
      servicio: null,
    });
  }
  for (const servicio of historial) {
    const activo = servicioEstaActivo(servicio.estado);
    const informe = servicio.informe?.descripcion ? recortar(servicio.informe.descripcion) : "";
    const paso = activo ? proximoPasoServicio(servicio.estado, { tecnico: servicio.tecnico, lado: "cliente" }) : informe;
    casos.push({
      clave: `servicio:${servicio.servicio_id}`,
      etapa: activo ? "servicio" : "historial",
      titulo: servicio.titulo,
      meta: [servicio.proveedor, paso].filter(Boolean).join(" · "),
      estado: servicio.estado,
      pedido: servicio.categoria ?? "",
      fecha: activo ? servicio.creado_en : (servicio.informe?.fecha ?? servicio.creado_en),
      abrir: `/cliente/solicitudes/${servicio.solicitud_id}`,
      solicitud: null,
      servicio,
    });
  }
  return casos;
}

function textoPedido(
  intencion: string | null | undefined,
  sintoma: string | null | undefined,
  categoriaFallback?: string,
): string {
  if (intencion) {
    const parte = [etiquetaIntencion(intencion), sintoma ? etiquetaRazon(intencion, sintoma) : ""]
      .filter(Boolean)
      .join(" · ");
    if (parte) return parte;
  }
  return categoriaFallback || "—";
}

function opcionesConPresentes(
  valores: string[],
  actual: string,
  etiqueta: (valor: string) => string = (v) => v,
): { valor: string; etiqueta: string }[] {
  const presentes = [...new Set(valores.filter(Boolean))].sort((a, b) => a.localeCompare(b, "es"));
  if (actual !== "todas" && !presentes.includes(actual)) presentes.unshift(actual);
  return [{ valor: "todas", etiqueta: "Todas" }, ...presentes.map((v) => ({ valor: v, etiqueta: etiqueta(v) }))];
}

function leyendaRazon(intencion: string): string {
  if (intencion === "instalar") return "¿Qué hay que instalar o configurar?";
  if (intencion === "asesoria") return "¿De qué quieres asesoría?";
  return "¿Qué está pasando?";
}

function mensajeRazon(intencion: string): string {
  if (intencion === "instalar") return "Elige qué hay que instalar o configurar.";
  if (intencion === "asesoria") return "Elige de qué quieres asesoría.";
  return "Elige qué te está pasando. Si no sabes, marca «No estoy seguro».";
}

function recortar(texto: string, max = 90): string {
  const t = texto.trim().replace(/\s+/g, " ");
  if (t.length <= max) return t;
  return `${t.slice(0, max).trimEnd()}…`;
}
