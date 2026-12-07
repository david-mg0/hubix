import { useState } from "react";
import { subirFotoCaso, type FotoCaso } from "../../api";
import { Button } from "@/components/ui/button";
import { Field, FieldLabel } from "@/components/ui/field";

export function GaleriaFotos({ fotos, etiqueta }: { fotos?: FotoCaso[] | null; etiqueta?: string }) {
  if (!fotos || fotos.length === 0) return null;
  return (
    <div className="nx-fotos">
      {etiqueta ? <p className="nx-fotos-eti">{etiqueta}</p> : null}
      <ul>
        {fotos.map((foto) => (
          <li key={foto.url}>
            <a href={foto.url} target="_blank" rel="noreferrer">
              <img src={foto.url} alt="Evidencia del caso" />
            </a>
          </li>
        ))}
      </ul>
    </div>
  );
}

export function SelectorFotos({
  fotos,
  onCambio,
  max = 3,
  etiqueta = "Fotos (hasta 3)",
}: {
  fotos: FotoCaso[];
  onCambio: (fotos: FotoCaso[]) => void;
  max?: number;
  etiqueta?: string;
}) {
  const [error, setError] = useState("");
  const [subiendo, setSubiendo] = useState(false);

  async function onArchivos(lista: FileList | null) {
    if (!lista || lista.length === 0) return;
    setError("");
    const cupo = max - fotos.length;
    const archivos = [...lista].slice(0, cupo);
    if (archivos.length === 0) {
      setError(`Máximo ${max} fotos`);
      return;
    }
    setSubiendo(true);
    try {
      const subidas: FotoCaso[] = [];
      for (const archivo of archivos) {
        subidas.push(await subirFotoCaso(archivo));
      }
      onCambio([...fotos, ...subidas]);
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo subir la foto");
    } finally {
      setSubiendo(false);
    }
  }

  return (
    <Field>
      <FieldLabel>{etiqueta}</FieldLabel>
      <p className="ayuda">JPG, PNG o WEBP.</p>
      {fotos.length > 0 ? (
        <ul className="nx-fotos-sel">
          {fotos.map((foto) => (
            <li key={foto.url}>
              <img src={foto.url} alt="" />
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => onCambio(fotos.filter((item) => item.url !== foto.url))}
              >
                Quitar
              </Button>
            </li>
          ))}
        </ul>
      ) : null}
      {fotos.length < max ? (
        <input
          type="file"
          accept="image/jpeg,image/png,image/webp,image/gif"
          multiple
          disabled={subiendo}
          onChange={(evento) => {
            void onArchivos(evento.target.files);
            evento.target.value = "";
          }}
        />
      ) : null}
      {subiendo ? <p className="ayuda">Subiendo…</p> : null}
      {error ? <p className="error">{error}</p> : null}
    </Field>
  );
}
