import { type FormEvent, type ReactNode, useState } from "react";
import {
  cerrarReclamacionAdmin,
  codigosMarcaTrabajosPara,
  ETIQUETAS_MARCA,
  registrarMarcaTrabajo,
  type CodigoMarca,
  type ExpedienteTrabajo,
  type PerfilAfectadoMarca,
  type TipoMarca,
} from "./api";
import { Desplegable } from "./components/Desplegable";
import { texto } from "./validarAlta";

const OPCIONES_PERFIL_MARCA = [
  { valor: "cliente", etiqueta: "Cliente" },
  { valor: "proveedor", etiqueta: "Proveedor" },
] as const;

const OPCIONES_TIPO_MARCA = [
  { valor: "advertencia", etiqueta: "Advertencia" },
  { valor: "sancion", etiqueta: "Sanción" },
] as const;

export function FormCerrarReclamacion({
  solicitudId,
  reclamacion,
  onActualizado,
}: {
  solicitudId: string;
  reclamacion: ExpedienteTrabajo["reclamaciones"][number];
  onActualizado: (e: ExpedienteTrabajo) => Promise<void>;
}) {
  const [desenlace, setDesenlace] = useState<"sancion" | "advertencia" | "no_aplica">("no_aplica");
  const [perfil, setPerfil] = useState<PerfilAfectadoMarca>(
    reclamacion.lado === "cliente" ? "proveedor" : "cliente",
  );
  const [codigo, setCodigo] = useState("");
  const [error, setError] = useState("");
  const [aviso, setAviso] = useState("");
  const [enviando, setEnviando] = useState(false);

  const codigos = codigosMarcaTrabajosPara(perfil);
  const conMarca = desenlace === "sancion" || desenlace === "advertencia";

  async function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const formulario = evento.currentTarget;
    setError("");
    setAviso("");
    const form = new FormData(formulario);

    if (!conMarca) {
      setEnviando(true);
      try {
        const siguiente = await cerrarReclamacionAdmin(solicitudId, reclamacion.id, { desenlace: "sin_marca" });
        setAviso("Reclamación cerrada sin marca.");
        await onActualizado(siguiente);
      } catch (causa) {
        setError(causa instanceof Error ? causa.message : "No se pudo cerrar la reclamación");
      } finally {
        setEnviando(false);
      }
      return;
    }

    const datos = {
      tipo: desenlace as TipoMarca,
      codigo: texto(form.get("codigo")) as CodigoMarca,
      descripcion: texto(form.get("descripcion")),
      perfil_afectado: perfil,
    };
    if (!datos.codigo) {
      setError("Elige una causa del catálogo");
      return;
    }
    if (!datos.descripcion) {
      setError("La descripción es obligatoria");
      return;
    }

    setEnviando(true);
    try {
      const siguiente = await cerrarReclamacionAdmin(solicitudId, reclamacion.id, {
        desenlace: "con_marca",
        ...datos,
      });
      setAviso("Reclamación cerrada y marca registrada.");
      await onActualizado(siguiente);
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo cerrar la reclamación");
    } finally {
      setEnviando(false);
    }
  }

  return (
    <form className="form-expediente form-detalle-caso form-cerrar-reclamacion" onSubmit={(e) => void enviar(e)}>
      <div className="form-cerrar-reclamacion-panel">
        <fieldset className="form-cerrar-reclamacion-desenlace">
          <legend>Desenlace</legend>
          <div className="form-cerrar-reclamacion-segmentado" role="radiogroup" aria-label="Desenlace">
            <label>
              <input
                type="radio"
                name="desenlace"
                checked={desenlace === "sancion"}
                onChange={() => setDesenlace("sancion")}
              />
              Sanción
            </label>
            <label>
              <input
                type="radio"
                name="desenlace"
                checked={desenlace === "advertencia"}
                onChange={() => setDesenlace("advertencia")}
              />
              Advertencia
            </label>
            <label>
              <input
                type="radio"
                name="desenlace"
                checked={desenlace === "no_aplica"}
                onChange={() => setDesenlace("no_aplica")}
              />
              No aplica
            </label>
          </div>
        </fieldset>

        {conMarca ? (
          <div className="form-cerrar-reclamacion-marca">
            <label className="campo-crm">
              Perfil afectado
              <Desplegable
                value={perfil}
                onChange={(valor) => {
                  setPerfil(valor as PerfilAfectadoMarca);
                  setCodigo("");
                }}
                opciones={OPCIONES_PERFIL_MARCA}
              />
            </label>
            <label className="campo-crm">
              Causa
              <Desplegable
                name="codigo"
                required
                value={codigo}
                placeholder="Elige del catálogo…"
                onChange={setCodigo}
                opciones={codigos.map((item) => ({
                  valor: item,
                  etiqueta: ETIQUETAS_MARCA[item],
                }))}
              />
            </label>
            <label className="campo-crm">
              Descripción
              <textarea name="descripcion" required rows={2} autoComplete="off" />
            </label>
          </div>
        ) : null}

        <div className="form-cerrar-reclamacion-acciones">
          {error ? <p className="error-crm form-cerrar-reclamacion-feedback">{error}</p> : null}
          {aviso ? <p className="aviso-crm form-cerrar-reclamacion-feedback">{aviso}</p> : null}
          <button type="submit" className="btn-crm btn-crm-principal" disabled={enviando}>
            {enviando ? "Cerrando…" : "Cerrar reclamación"}
          </button>
        </div>
      </div>
    </form>
  );
}

export type FeedbackMarcaCasoModal = { texto: string; tipo: "ok" | "error" };

export function FormMarcaCaso({
  solicitudId,
  onActualizado,
  onFeedback,
  pie,
}: {
  solicitudId: string;
  onActualizado: (e: ExpedienteTrabajo) => Promise<void>;
  onFeedback?: (feedback: FeedbackMarcaCasoModal | null) => void;
  pie?: ReactNode;
}) {
  const [perfil, setPerfil] = useState<PerfilAfectadoMarca>("proveedor");
  const [codigo, setCodigo] = useState("");
  const [enviando, setEnviando] = useState(false);
  const codigos = codigosMarcaTrabajosPara(perfil);

  async function enviar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    const formulario = evento.currentTarget;
    onFeedback?.(null);
    const form = new FormData(formulario);
    const datos = {
      tipo: texto(form.get("tipo")) as TipoMarca,
      codigo: texto(form.get("codigo")) as CodigoMarca,
      descripcion: texto(form.get("descripcion")),
      perfil_afectado: perfil,
    };
    if (!datos.codigo) {
      onFeedback?.({ texto: "Elige una causa del catálogo", tipo: "error" });
      return;
    }
    if (!datos.descripcion) {
      onFeedback?.({ texto: "La descripción es obligatoria", tipo: "error" });
      return;
    }
    setEnviando(true);
    try {
      const siguiente = await registrarMarcaTrabajo(solicitudId, datos);
      formulario.reset();
      setCodigo("");
      onFeedback?.({ texto: "Marca del caso registrada.", tipo: "ok" });
      await onActualizado(siguiente);
    } catch (causa) {
      onFeedback?.({
        texto: causa instanceof Error ? causa.message : "No se pudo registrar la marca",
        tipo: "error",
      });
    } finally {
      setEnviando(false);
    }
  }

  return (
    <form className="form-expediente form-detalle-caso form-marca-caso-modal" onSubmit={(e) => void enviar(e)}>
      <div className="modal-marcas-caso-form-campos">
        <div className="modal-marcas-caso-selectores">
          <label className="campo-crm">
            Perfil afectado
            <Desplegable
              value={perfil}
              onChange={(valor) => {
                setPerfil(valor as PerfilAfectadoMarca);
                setCodigo("");
              }}
              opciones={OPCIONES_PERFIL_MARCA}
            />
          </label>
          <label className="campo-crm">
            Tipo
            <Desplegable name="tipo" defaultValue="advertencia" opciones={OPCIONES_TIPO_MARCA} />
          </label>
          <label className="campo-crm modal-marcas-caso-causa">
            Causa
            <Desplegable
              name="codigo"
              required
              value={codigo}
              placeholder="Elige del catálogo…"
              onChange={setCodigo}
              opciones={codigos.map((item) => ({
                valor: item,
                etiqueta: ETIQUETAS_MARCA[item],
              }))}
            />
          </label>
        </div>
        <label className="campo-crm">
          Descripción
          <textarea name="descripcion" required rows={2} autoComplete="off" className="modal-marcas-caso-textarea" />
        </label>
      </div>
      <div className="modal-marcas-caso-form-acciones">
        {pie ? <div className="modal-marcas-caso-form-acciones-izq">{pie}</div> : null}
        <button type="submit" className="btn-crm btn-crm-principal" disabled={enviando}>
          {enviando ? "Registrando…" : "Registrar"}
        </button>
      </div>
    </form>
  );
}
