import { useMemo } from "react";
import {
  INTENCIONES_SOLICITUD,
  RAZONES_ASESORIA,
  RAZONES_INSTALAR,
  SINTOMAS_SOLICITUD,
  type GuiaRazon,
} from "../api";
import { cn } from "cn";
import { ArrowRightIcon } from "lucide-react";
import { FieldDescription, FieldLegend, FieldSet } from "@/components/ui/field";

export type CoberturaEstado = {
  intenciones: string[];
  razones: Array<{ intencion: string; codigo: string }>;
};

function razonesCatalogo(intencion: string): readonly GuiaRazon[] {
  if (intencion === "instalar") return RAZONES_INSTALAR;
  if (intencion === "asesoria") return RAZONES_ASESORIA;
  if (intencion === "arreglar" || intencion === "diagnosticar") return SINTOMAS_SOLICITUD;
  return [];
}

type Props = {
  valor: CoberturaEstado;
  onChange: (siguiente: CoberturaEstado) => void;
  idPrefijo?: string;
  soloLectura?: boolean;
  className?: string;
  classNameIntenciones?: string;
  classNameRazones?: string;
  grillaClassName?: string;
};

export function CoberturaProveedorCampos({
  valor,
  onChange,
  idPrefijo = "cobertura",
  soloLectura = false,
  className,
  classNameIntenciones,
  classNameRazones,
  grillaClassName,
}: Props) {
  const intencionesMarcadas = useMemo(() => new Set(valor.intenciones), [valor.intenciones]);
  const razonOn = useMemo(() => {
    const mapa = new Set<string>();
    for (const item of valor.razones) {
      mapa.add(`${item.intencion}:${item.codigo}`);
    }
    return mapa;
  }, [valor.razones]);

  const razonesVisibles = useMemo(() => {
    const items: Array<GuiaRazon & { intencion: string }> = [];
    for (const intencion of valor.intenciones) {
      for (const razon of razonesCatalogo(intencion)) {
        items.push({ ...razon, intencion });
      }
    }
    return items;
  }, [valor.intenciones]);

  function alternarIntencion(codigo: string) {
    if (soloLectura) return;
    const marca = intencionesMarcadas.has(codigo);
    const intenciones = marca
      ? valor.intenciones.filter((item) => item !== codigo)
      : [...valor.intenciones, codigo];
  const razones = marca
      ? valor.razones.filter((item) => item.intencion !== codigo)
      : valor.razones;
    onChange({ intenciones, razones });
  }

  function alternarRazon(intencion: string, codigo: string) {
    if (soloLectura) return;
    const clave = `${intencion}:${codigo}`;
    const marca = razonOn.has(clave);
    const razones = marca
      ? valor.razones.filter((item) => !(item.intencion === intencion && item.codigo === codigo))
      : [...valor.razones, { intencion, codigo }];
    onChange({ ...valor, razones });
  }

  const clasesGrilla = cn("nx-sintomas", grillaClassName);

  return (
    <div className={cn("cobertura-proveedor-campos", className)}>
      <FieldSet className={classNameIntenciones}>
        <FieldLegend>¿Qué tipo de trabajo atienden?</FieldLegend>
        <div className={clasesGrilla}>
          {INTENCIONES_SOLICITUD.map((item) => (
            <label
              key={item.valor}
              className="nx-sintoma"
              data-on={intencionesMarcadas.has(item.valor) ? "true" : "false"}
            >
              <input
                type="checkbox"
                id={`${idPrefijo}-int-${item.valor}`}
                checked={intencionesMarcadas.has(item.valor)}
                disabled={soloLectura}
                onChange={() => alternarIntencion(item.valor)}
              />
              <span>
                <strong>{item.etiqueta}</strong>
                <span>{item.texto}</span>
              </span>
            </label>
          ))}
        </div>
      </FieldSet>
      <FieldSet className={classNameRazones}>
        <FieldLegend>¿Qué síntomas o encargos cubren?</FieldLegend>
        {valor.intenciones.length === 0 ? (
          grillaClassName ? (
            <p className="perfil-cobertura-vacio" role="status">
              <ArrowRightIcon aria-hidden />
              <span>
                Marca al menos un tipo de trabajo arriba; aquí aparecerán los síntomas y encargos que puedes cubrir.
              </span>
            </p>
          ) : (
            <FieldDescription>Elige primero el tipo de trabajo.</FieldDescription>
          )
        ) : (
          <div className={clasesGrilla}>
            {razonesVisibles.map((item) => {
              const clave = `${item.intencion}:${item.valor}`;
              return (
                <label key={clave} className="nx-sintoma" data-on={razonOn.has(clave) ? "true" : "false"}>
                  <input
                    type="checkbox"
                    checked={razonOn.has(clave)}
                    disabled={soloLectura}
                    onChange={() => alternarRazon(item.intencion, item.valor)}
                  />
                  <span>
                    <strong>{item.etiqueta}</strong>
                    <span>{item.ejemplo}</span>
                  </span>
                </label>
              );
            })}
          </div>
        )}
      </FieldSet>
    </div>
  );
}

export function validarCobertura(valor: CoberturaEstado): string | null {
  if (valor.intenciones.length === 0) return "Indica al menos un tipo de trabajo";
  if (valor.razones.length === 0) return "Indica al menos un síntoma o encargo";
  const permitidas = new Set(valor.intenciones);
  for (const item of valor.razones) {
    if (!permitidas.has(item.intencion)) return "Hay un encargo de un tipo de trabajo que no marcaste";
  }
  return null;
}