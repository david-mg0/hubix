import { Fragment, useState, type CSSProperties } from "react";
import { cn } from "cn";
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectSeparator,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import "./desplegable.css";

export type OpcionDesplegable = {
  valor: string;
  etiqueta: string;
  deshabilitada?: boolean;
  /** Agrupa la opción bajo un título. Un título distinto abre otro grupo, separado del anterior. */
  grupo?: string;
};

export function Desplegable({
  name,
  value,
  defaultValue,
  onChange,
  opciones,
  placeholder = "Elige…",
  required,
  disabled,
  id,
  className,
  listaClassName,
  style,
  size = "default",
  "aria-label": ariaLabel,
}: {
  name?: string;
  value?: string;
  defaultValue?: string;
  onChange?: (valor: string) => void;
  opciones: readonly OpcionDesplegable[];
  placeholder?: string;
  required?: boolean;
  disabled?: boolean;
  id?: string;
  className?: string;
  listaClassName?: string;
  style?: CSSProperties;
  size?: "sm" | "default";
  "aria-label"?: string;
}) {
  const [interno, setInterno] = useState(defaultValue ?? "");
  const actual = value ?? interno;
  const etiqueta = opciones.find((opcion) => opcion.valor === actual)?.etiqueta;

  function cambiar(siguiente: string) {
    if (value === undefined) setInterno(siguiente);
    onChange?.(siguiente);
  }

  return (
    <span className="desplegable" style={style}>
      {name ? <input type="hidden" name={name} value={actual} required={Boolean(required && !actual)} /> : null}
      <Select value={actual || undefined} onValueChange={cambiar} disabled={disabled} required={required}>
        <SelectTrigger
          id={id}
          size={size}
          aria-label={ariaLabel}
          title={etiqueta}
          className={cn("desplegable-disparo", className)}
        >
          <SelectValue placeholder={placeholder} />
        </SelectTrigger>
        <SelectContent position="popper" align="start" className={cn("desplegable-lista", listaClassName)}>
          {opciones.some((opcion) => opcion.grupo)
            ? agruparOpciones(opciones).map((grupo, indice) => (
                <Fragment key={grupo.titulo ?? `sin-grupo-${indice}`}>
                  {indice > 0 ? <SelectSeparator /> : null}
                  <SelectGroup>
                    {grupo.titulo ? <SelectLabel>{grupo.titulo}</SelectLabel> : null}
                    {grupo.opciones.map((opcion) => (
                      <OpcionItem key={opcion.valor} opcion={opcion} />
                    ))}
                  </SelectGroup>
                </Fragment>
              ))
            : opciones.map((opcion) => <OpcionItem key={opcion.valor} opcion={opcion} />)}
        </SelectContent>
      </Select>
    </span>
  );
}

function OpcionItem({ opcion }: { opcion: OpcionDesplegable }) {
  return (
    <SelectItem value={opcion.valor} disabled={opcion.deshabilitada} title={opcion.etiqueta}>
      {opcion.etiqueta}
    </SelectItem>
  );
}

function agruparOpciones(opciones: readonly OpcionDesplegable[]) {
  const grupos: { titulo?: string; opciones: OpcionDesplegable[] }[] = [];
  for (const opcion of opciones) {
    const ultimo = grupos[grupos.length - 1];
    if (ultimo && ultimo.titulo === opcion.grupo) ultimo.opciones.push(opcion);
    else grupos.push({ titulo: opcion.grupo, opciones: [opcion] });
  }
  return grupos;
}
