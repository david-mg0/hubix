import { useCallback, useEffect, useState } from "react";
import {
  editarPerfilProveedorAdmin,
  obtenerPerfilProveedorAdmin,
  type PerfilProveedorCobertura,
} from "../../api";
import {
  CoberturaProveedorCampos,
  validarCobertura,
  type CoberturaEstado,
} from "../../components/CoberturaProveedorCampos";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";

function aEstado(perfil: PerfilProveedorCobertura): CoberturaEstado {
  return {
    intenciones: [...perfil.intenciones],
    razones: perfil.razones.map((item) => ({ intencion: item.intencion, codigo: item.codigo })),
  };
}

function EtiquetasCobertura({ etiquetas }: { etiquetas: string[] }) {
  return (
    <div className="flex flex-wrap gap-1.5">
      {etiquetas.map((texto) => (
        <Badge key={texto} variant="secondary">
          {texto}
        </Badge>
      ))}
    </div>
  );
}

function CategoriasDerivadas({ nombres }: { nombres: string[] }) {
  return (
    <div className="flex flex-wrap items-center gap-1.5 text-sm">
      <span className="text-muted-foreground">Categorías derivadas:</span>
      {nombres.map((nombre) => (
        <Badge key={nombre} variant="outline">
          {nombre}
        </Badge>
      ))}
    </div>
  );
}

export function AdminCoberturaProveedor({
  perfilProveedorId,
  onAviso,
  onError,
}: {
  perfilProveedorId: string;
  onAviso: (mensaje: string) => void;
  onError: (mensaje: string) => void;
}) {
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [editando, setEditando] = useState(false);
  const [nombre, setNombre] = useState("");
  const [descripcion, setDescripcion] = useState("");
  const [cobertura, setCobertura] = useState<CoberturaEstado>({ intenciones: [], razones: [] });
  const [derivadas, setDerivadas] = useState<string[]>([]);
  const [etiquetas, setEtiquetas] = useState<string[]>([]);

  const recargar = useCallback(async () => {
    setCargando(true);
    onError("");
    try {
      const perfil = await obtenerPerfilProveedorAdmin(perfilProveedorId);
      setNombre(perfil.nombre_comercial);
      setDescripcion(perfil.descripcion);
      setCobertura(aEstado(perfil));
      setDerivadas(perfil.categorias_derivadas);
      setEtiquetas(perfil.razones.map((r) => `${r.etiqueta_intencion}: ${r.etiqueta_razon}`));
    } catch (causa) {
      onError(causa instanceof Error ? causa.message : "No se pudo cargar la cobertura");
    } finally {
      setCargando(false);
    }
  }, [perfilProveedorId, onError]);

  useEffect(() => {
    void recargar();
  }, [recargar]);

  async function guardar() {
    const fallo = validarCobertura(cobertura);
    if (fallo) {
      onError(fallo);
      return;
    }
    setGuardando(true);
    onError("");
    onAviso("");
    try {
      const perfil = await editarPerfilProveedorAdmin(perfilProveedorId, {
        nombre_comercial: nombre.trim(),
        descripcion: descripcion.trim(),
        cobertura,
      });
      setDerivadas(perfil.categorias_derivadas);
      setEtiquetas(perfil.razones.map((r) => `${r.etiqueta_intencion}: ${r.etiqueta_razon}`));
      setEditando(false);
      onAviso("Cobertura del proveedor actualizada.");
    } catch (causa) {
      onError(causa instanceof Error ? causa.message : "No se pudo guardar");
    } finally {
      setGuardando(false);
    }
  }

  if (cargando) {
    return <p className="text-sm text-muted-foreground">Cargando cobertura…</p>;
  }

  return (
    <div className="flex flex-col gap-3">
      {!editando ? (
        <>
          <dl className="props-crm">
            <dt>Nombre comercial</dt>
            <dd>{nombre}</dd>
            <dt>Presentación</dt>
            <dd>{descripcion}</dd>
          </dl>
          {etiquetas.length > 0 ? (
            <EtiquetasCobertura etiquetas={etiquetas} />
          ) : (
            <p className="text-sm text-muted-foreground">Sin cobertura definida.</p>
          )}
          {derivadas.length > 0 ? <CategoriasDerivadas nombres={derivadas} /> : null}
          <Button type="button" size="sm" variant="outline" onClick={() => setEditando(true)}>
            Editar cobertura
          </Button>
        </>
      ) : (
        <FieldGroup className="gap-4">
          <Field>
            <FieldLabel htmlFor="admin-perfil-nombre">Nombre comercial</FieldLabel>
            <Input id="admin-perfil-nombre" value={nombre} onChange={(e) => setNombre(e.target.value)} />
          </Field>
          <Field>
            <FieldLabel htmlFor="admin-perfil-descripcion">Presentación</FieldLabel>
            <Textarea
              id="admin-perfil-descripcion"
              rows={3}
              value={descripcion}
              onChange={(e) => setDescripcion(e.target.value)}
            />
          </Field>
          <CoberturaProveedorCampos valor={cobertura} onChange={setCobertura} idPrefijo="admin-cobertura" />
          <div className="flex flex-wrap gap-2">
            <Button type="button" size="sm" disabled={guardando} onClick={() => void guardar()}>
              Guardar cobertura
            </Button>
            <Button
              type="button"
              size="sm"
              variant="outline"
              disabled={guardando}
              onClick={() => {
                setEditando(false);
                void recargar();
              }}
            >
              Cancelar
            </Button>
          </div>
        </FieldGroup>
      )}
    </div>
  );
}