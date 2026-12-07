import { type FormEvent, useState } from "react";
import {
  asignarTecnicoServicio,
  esProveedor,
  etiquetaIntencion,
  iniciarServicio,
  registrarInforme,
  terminarServicio,
  tipoInformeSugerido,
  TIPOS_INFORME,
  type ServicioDetalle,
  type TipoInforme,
  type Usuario,
} from "../../api";
import { useSesion } from "../../sesion";
import { esPendienteInforme, tituloEstado, tituloTipoInforme } from "../../utilidades/formato";
import { SelectorFotos } from "./FotosCaso";
import { Button } from "@/components/ui/button";
import { Field, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";

type Props = {
  detalle: ServicioDetalle;
  ocupado: boolean;
  setOcupado: (v: boolean) => void;
  setError: (msg: string) => void;
  onActualizado: () => Promise<void>;
  tecnicos?: { id: string; nombre: string }[];
};

function esTecnicoAsignado(usuario: Usuario, tecnicoId: string | null): boolean {
  if (!tecnicoId) return false;
  if (usuario.funcion === "tecnico" || usuario.funcion === "administrativo_campo") {
    return tecnicoId === usuario.id;
  }
  return false;
}

export function CampoServicioAcciones({ detalle, ocupado, setOcupado, setError, onActualizado, tecnicos = [] }: Props) {
  const { usuario } = useSesion();
  if (!usuario) return null;

  const esAdminProveedor = esProveedor(usuario.tipo_cuenta) && usuario.funcion === "administrativo";
  const tecnicoId = detalle.tecnico_usuario_id ?? null;
  const esAsignado = esTecnicoAsignado(usuario, tecnicoId);
  const estado = detalle.estado.toLowerCase();
  const puedeAsignar =
    esAdminProveedor &&
    estado === "pendiente" &&
    !tecnicoId &&
    (usuario.tipo_cuenta === "empresa" || usuario.tipo_cuenta === "negocio");
  const puedeIniciarCampo = estado === "pendiente" && tecnicoId != null && esAsignado;
  const puedeIniciarAdmin = esAdminProveedor && estado === "pendiente" && tecnicoId != null;
  const puedeIniciar = puedeIniciarCampo || puedeIniciarAdmin;
  const puedeTerminarCampo = estado === "en_curso" && esAsignado;
  const puedeTerminarAdmin = esAdminProveedor && estado === "en_curso";
  const puedeTerminar = puedeTerminarCampo || puedeTerminarAdmin;
  const puedeInformeCampo =
    esPendienteInforme(detalle.estado) &&
    (usuario.funcion === "tecnico" || usuario.funcion === "administrativo_campo");
  const puedeInformeAdmin = esPendienteInforme(detalle.estado) && esAdminProveedor;
  const puedeInforme = puedeInformeCampo || puedeInformeAdmin;

  if (!puedeAsignar && !puedeIniciar && !puedeTerminar && !puedeInforme) {
    return (
      <div className="dsc-campo-panel">
        <div className="dsc-campo-tarjeta">
          <h3>En espera</h3>
          <p className="dsc-ayuda">
            {estado === "pendiente" && !tecnicoId
              ? esAdminProveedor
                ? "Asigna un técnico del perfil para poder iniciar."
                : "El perfil debe asignarte antes de poder iniciar."
              : "No hay acciones pendientes en este trabajo."}
          </p>
          <p className="dsc-ayuda dsc-campo-estado">
            Estado actual: <strong>{tituloEstado(detalle.estado)}</strong>
          </p>
        </div>
      </div>
    );
  }

  async function conAccion(accion: () => Promise<unknown>) {
    setOcupado(true);
    setError("");
    try {
      await accion();
      await onActualizado();
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo completar la acción");
    } finally {
      setOcupado(false);
    }
  }

  const fase =
    puedeInforme ? "informe" : puedeTerminar ? "en_curso" : puedeIniciar ? "pendiente" : "espera";

  return (
    <div className="dsc-campo-panel">
      {puedeAsignar ? (
        <FormAsignarTecnico
          ocupado={ocupado}
          usuario={usuario}
          tecnicos={tecnicos}
          onEnviar={(id) => void conAccion(() => asignarTecnicoServicio(detalle.id, id))}
        />
      ) : null}
      <ol className="dsc-campo-pasos" aria-label="Avance en campo">
        <li data-estado={estado === "pendiente" && !puedeIniciar ? "actual" : estado !== "pendiente" ? "hecho" : "actual"}>
          Asignación
        </li>
        <li
          data-estado={
            estado === "en_curso" || puedeTerminar
              ? "actual"
              : estado === "pendiente_historial" || esPendienteInforme(detalle.estado) || estado === "cerrado"
                ? "hecho"
                : "pendiente"
          }
        >
          En sitio
        </li>
        <li data-estado={puedeInforme ? "actual" : estado === "cerrado" ? "hecho" : "pendiente"}>
          Informe
        </li>
      </ol>

      {fase === "pendiente" ? (
        <div className="dsc-campo-tarjeta dsc-campo-tarjeta-accion">
          <h3>Siguiente paso</h3>
          <p className="dsc-ayuda">Confirma el arranque en sitio dentro del plazo pactado.</p>
          <div className="dsc-campo-acciones-fila">
            <Button type="button" disabled={ocupado} onClick={() => void conAccion(() => iniciarServicio(detalle.id))}>
              Iniciar trabajo
            </Button>
          </div>
        </div>
      ) : null}

      {fase === "en_curso" ? (
        <div className="dsc-campo-tarjeta dsc-campo-tarjeta-accion">
          <h3>Trabajo en curso</h3>
          <p className="dsc-ayuda">Al terminar en el sitio, marca el cierre para pasar al informe.</p>
          <div className="dsc-campo-acciones-fila">
            <Button type="button" disabled={ocupado} onClick={() => void conAccion(() => terminarServicio(detalle.id))}>
              Terminar en sitio
            </Button>
          </div>
        </div>
      ) : null}

      {fase === "informe" ? (
        <FormInformeCampo
          ocupado={ocupado}
          intencion={detalle.intencion}
          onEnviar={(datos) => void conAccion(() => registrarInforme(detalle.id, datos))}
        />
      ) : null}

      {fase === "espera" ? (
        <div className="dsc-campo-tarjeta">
          <p className="dsc-ayuda dsc-campo-estado">
            Estado actual: <strong>{tituloEstado(detalle.estado)}</strong>
          </p>
        </div>
      ) : null}
    </div>
  );
}

function FormInformeCampo({
  ocupado,
  intencion,
  onEnviar,
}: {
  ocupado: boolean;
  intencion?: string | null;
  onEnviar: (datos: {
    descripcion: string;
    tipo: TipoInforme;
    detalle_pieza?: string;
    fotos?: { url: string; public_id?: string | null }[];
  }) => void;
}) {
  const [tipo, setTipo] = useState<TipoInforme>(() => tipoInformeSugerido(intencion));
  const [fotos, setFotos] = useState<{ url: string; public_id?: string | null }[]>([]);
  const [aviso, setAviso] = useState("");
  const pedido = etiquetaIntencion(intencion);

  function onSubmit(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const fd = new FormData(evento.currentTarget);
    const descripcion = String(fd.get("descripcion") ?? "").trim();
    const pieza = String(fd.get("pieza") ?? "").trim();
    if (!descripcion) return;
    if (tipo === "cambio_de_pieza" && !pieza) {
      setAviso("Indica la pieza cambiada.");
      return;
    }
    setAviso("");
    onEnviar({
      descripcion,
      tipo,
      detalle_pieza: tipo === "cambio_de_pieza" ? pieza : undefined,
      fotos,
    });
  }

  const etiquetaTipo = tituloTipoInforme(tipo);

  return (
    <form className="dsc-campo-tarjeta dsc-informe-campo" onSubmit={onSubmit}>
      <header className="dsc-informe-campo-cab">
        <h3>Registrar informe</h3>
        <p className="dsc-ayuda">
          Describe lo hecho en sitio. El tipo es lo que hiciste, aunque la solicitud pidiera otra cosa.
          {pedido ? ` Esta solicitud pedía: ${pedido}.` : ""} Al enviarlo, el trabajo se cierra en el expediente.
        </p>
      </header>

      {aviso ? <p className="error dsc-error dsc-informe-aviso">{aviso}</p> : null}

      <section className="dsc-informe-bloque" aria-labelledby="campo-inf-que">
        <h4 id="campo-inf-que">Qué se hizo</h4>
        <div className="dsc-informe-campos">
          <Field>
            <FieldLabel htmlFor="campo-inf-tipo">Tipo de trabajo</FieldLabel>
            <select
              id="campo-inf-tipo"
              name="tipo"
              className="nx-select-nativo dsc-informe-select"
              value={tipo}
              onChange={(e) => setTipo(e.target.value as TipoInforme)}
              disabled={ocupado}
            >
              {TIPOS_INFORME.map((item) => (
                <option key={item.valor} value={item.valor}>
                  {item.etiqueta}
                </option>
              ))}
            </select>
            <p className="dsc-ayuda dsc-informe-hint">Vista previa: {etiquetaTipo}</p>
          </Field>
          {tipo === "cambio_de_pieza" ? (
            <Field>
              <FieldLabel htmlFor="campo-inf-pieza">Pieza instalada o reemplazada</FieldLabel>
              <Input id="campo-inf-pieza" name="pieza" disabled={ocupado} placeholder="Modelo, serie o referencia" />
            </Field>
          ) : null}
          <Field className="dsc-informe-desc">
            <FieldLabel htmlFor="campo-inf-desc">Descripción del trabajo</FieldLabel>
            <Textarea
              id="campo-inf-desc"
              name="descripcion"
              rows={5}
              required
              disabled={ocupado}
              placeholder={placeholderInforme(tipo)}
            />
          </Field>
        </div>
      </section>

      <section className="dsc-informe-bloque" aria-labelledby="campo-inf-evidencia">
        <h4 id="campo-inf-evidencia">Evidencia</h4>
        <p className="dsc-ayuda">Hasta tres fotos del resultado (JPG, PNG o WEBP).</p>
        <div className="dsc-informe-fotos">
          <SelectorFotos fotos={fotos} onCambio={setFotos} etiqueta="Fotos del trabajo" />
        </div>
      </section>

      <footer className="dsc-informe-pie">
        <Button type="submit" className="dsc-informe-enviar" disabled={ocupado}>
          {ocupado ? "Enviando…" : "Enviar informe y cerrar"}
        </Button>
      </footer>
    </form>
  );
}

function FormAsignarTecnico({
  ocupado,
  usuario,
  tecnicos,
  onEnviar,
}: {
  ocupado: boolean;
  usuario: Usuario;
  tecnicos: { id: string; nombre: string }[];
  onEnviar: (id: string) => void;
}) {
  const [tecnico, setTecnico] = useState(usuario.tipo_cuenta === "negocio" ? usuario.id : "");

  return (
    <form
      className="dsc-campo-tarjeta dsc-campo-tarjeta-accion"
      onSubmit={(e) => {
        e.preventDefault();
        if (!tecnico) return;
        onEnviar(tecnico);
      }}
    >
      <h3>Asignar técnico</h3>
      <p className="dsc-ayuda">Elige quién atiende en sitio antes de iniciar el servicio.</p>
      <Field>
        <FieldLabel htmlFor="campo-asignar-tecnico">Técnico del perfil</FieldLabel>
        <select
          id="campo-asignar-tecnico"
          className="nx-select-nativo dsc-informe-select"
          value={tecnico}
          onChange={(e) => setTecnico(e.target.value)}
          disabled={ocupado}
          required
        >
          <option value="" disabled>
            Elegir…
          </option>
          {usuario.tipo_cuenta === "negocio" ? (
            <option value={usuario.id}>{usuario.nombre} (campo)</option>
          ) : (
            tecnicos.map((t) => (
              <option key={t.id} value={t.id}>
                {t.nombre}
              </option>
            ))
          )}
        </select>
      </Field>
      <div className="dsc-campo-acciones-fila">
        <Button type="submit" disabled={ocupado || !tecnico}>
          Asignar
        </Button>
      </div>
    </form>
  );
}

function placeholderInforme(tipo: TipoInforme): string {
  if (tipo === "diagnostico") return "Qué revisaste y qué encontraste.";
  if (tipo === "instalacion") return "Qué instalaste o configuraste y cómo quedó.";
  if (tipo === "asesoria") return "Qué consultaron y qué recomendaste.";
  if (tipo === "cambio_de_pieza") return "Qué pieza cambiaste y cómo quedó el equipo.";
  if (tipo === "otro_servicio") return "Qué se hizo en este trabajo.";
  return "Qué revisaste, qué fallaba y cómo quedó resuelto.";
}