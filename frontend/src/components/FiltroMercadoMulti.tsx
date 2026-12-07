import { useMemo } from "react";
import { ChevronDownIcon } from "lucide-react";
import {
  etiquetaCortaIntencion,
  INTENCIONES_SOLICITUD,
  RAZONES_ASESORIA,
  RAZONES_INSTALAR,
  razonesDeIntencion,
  SINTOMAS_SOLICITUD,
} from "../api";
import { cn } from "cn";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";

type OpcionFiltro = { valor: string; etiqueta: string };
type GrupoOpcionesFiltro = { encabezado: string; opciones: OpcionFiltro[] };

export type ModoFiltroMercado = "todos" | "perfil" | "personalizado";

export type FiltroMercadoEstado = {
  modo: ModoFiltroMercado;
  valores: string[];
};

const CODIGOS_RAZON = [
  ...SINTOMAS_SOLICITUD.map((item) => item.valor),
  ...RAZONES_INSTALAR.map((item) => item.valor),
  ...RAZONES_ASESORIA.map((item) => item.valor),
].filter((valor, indice, lista) => lista.indexOf(valor) === indice);

function etiquetaCodigoRazon(codigo: string) {
  const sintoma = SINTOMAS_SOLICITUD.find((item) => item.valor === codigo);
  if (sintoma) return sintoma.etiqueta;
  const instalar = RAZONES_INSTALAR.find((item) => item.valor === codigo);
  if (instalar) return instalar.etiqueta;
  const asesoria = RAZONES_ASESORIA.find((item) => item.valor === codigo);
  if (asesoria) return asesoria.etiqueta;
  return codigo;
}

function textoDisparador(estado: FiltroMercadoEstado, opciones: OpcionFiltro[]) {
  if (estado.modo === "todos") return "Todos";
  if (estado.modo === "perfil") return "Mi perfil";
  if (estado.valores.length === 0) return "Elige…";
  if (estado.valores.length === 1) {
    return opciones.find((item) => item.valor === estado.valores[0])?.etiqueta ?? "1 selección";
  }
  if (estado.valores.length === 2) {
    const etiquetas = estado.valores
      .map((valor) => opciones.find((item) => item.valor === valor)?.etiqueta)
      .filter(Boolean);
    return etiquetas.join(", ");
  }
  return `${estado.valores.length} seleccionados`;
}

function alternarOpcionPersonalizada(
  estado: FiltroMercadoEstado,
  valor: string,
  marcado: boolean,
  onCambio: (valor: FiltroMercadoEstado) => void,
) {
  if (marcado) {
    const base = estado.modo === "personalizado" ? estado.valores : [];
    onCambio({ modo: "personalizado", valores: [...new Set([...base, valor])] });
  } else {
    const siguientes = estado.valores.filter((v) => v !== valor);
    onCambio(
      siguientes.length ? { modo: "personalizado", valores: siguientes } : { modo: "todos", valores: [] },
    );
  }
}

function FiltroMercadoDropdown({
  id,
  etiqueta,
  estado,
  onCambio,
  opciones,
  grupos,
  ancho = "11rem",
}: {
  id: string;
  etiqueta: string;
  estado: FiltroMercadoEstado;
  onCambio: (valor: FiltroMercadoEstado) => void;
  opciones: OpcionFiltro[];
  grupos?: GrupoOpcionesFiltro[];
  ancho?: string;
}) {
  const disparador = useMemo(() => textoDisparador(estado, opciones), [estado, opciones]);

  return (
    <span className="vl-filtro">
      <span className="vl-filtro-etiq" id={`${id}-etiq`}>
        {etiqueta}
      </span>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button
            id={id}
            type="button"
            variant="outline"
            size="sm"
            className={cn("desplegable-disparo h-auto w-full min-w-0 justify-between font-medium")}
            style={{ minWidth: ancho }}
            aria-labelledby={`${id}-etiq`}
          >
            <span className="truncate text-left">{disparador}</span>
            <ChevronDownIcon className="size-4 shrink-0 opacity-60" aria-hidden />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" className="max-h-80 w-72 overflow-y-auto">
          <DropdownMenuCheckboxItem
            checked={estado.modo === "todos"}
            onCheckedChange={(marcado) => {
              if (marcado) onCambio({ modo: "todos", valores: [] });
            }}
            onSelect={(e) => e.preventDefault()}
          >
            Todos
          </DropdownMenuCheckboxItem>
          <DropdownMenuCheckboxItem
            checked={estado.modo === "perfil"}
            onCheckedChange={(marcado) => {
              if (marcado) onCambio({ modo: "perfil", valores: [] });
            }}
            onSelect={(e) => e.preventDefault()}
          >
            Las mismas que mi perfil
          </DropdownMenuCheckboxItem>
          <DropdownMenuSeparator />
          {grupos
            ? grupos.map((grupo, indice) => (
                <span key={grupo.encabezado} className="contents">
                  {indice > 0 ? <DropdownMenuSeparator /> : null}
                  <DropdownMenuLabel>{grupo.encabezado}</DropdownMenuLabel>
                  {grupo.opciones.map((item) => (
                    <DropdownMenuCheckboxItem
                      key={`${grupo.encabezado}-${item.valor}`}
                      checked={estado.modo === "personalizado" && estado.valores.includes(item.valor)}
                      onCheckedChange={(marcado) =>
                        alternarOpcionPersonalizada(estado, item.valor, marcado === true, onCambio)
                      }
                      onSelect={(e) => e.preventDefault()}
                    >
                      {item.etiqueta}
                    </DropdownMenuCheckboxItem>
                  ))}
                </span>
              ))
            : opciones.map((item) => (
                <DropdownMenuCheckboxItem
                  key={item.valor}
                  checked={estado.modo === "personalizado" && estado.valores.includes(item.valor)}
                  onCheckedChange={(marcado) =>
                    alternarOpcionPersonalizada(estado, item.valor, marcado === true, onCambio)
                  }
                  onSelect={(e) => e.preventDefault()}
                >
                  {item.etiqueta}
                </DropdownMenuCheckboxItem>
              ))}
        </DropdownMenuContent>
      </DropdownMenu>
    </span>
  );
}

type Props = {
  intenciones: FiltroMercadoEstado;
  sintomas: FiltroMercadoEstado;
  onIntenciones: (valor: FiltroMercadoEstado) => void;
  onSintomas: (valor: FiltroMercadoEstado) => void;
};

export function FiltroMercadoMulti({ intenciones, sintomas, onIntenciones, onSintomas }: Props) {
  const opcionesIntencion = useMemo(
    () => INTENCIONES_SOLICITUD.map((item) => ({ valor: item.valor, etiqueta: item.etiquetaCorta })),
    [],
  );
  const gruposRazonMercado = useMemo<GrupoOpcionesFiltro[]>(
    () =>
      INTENCIONES_SOLICITUD.map((intencion) => ({
        encabezado: intencion.etiquetaCorta,
        opciones: razonesDeIntencion(intencion.valor).map((item) => ({
          valor: item.valor,
          etiqueta: item.etiqueta,
        })),
      })),
    [],
  );
  const opcionesSintoma = useMemo(
    () => CODIGOS_RAZON.map((valor) => ({ valor, etiqueta: etiquetaCodigoRazon(valor) })),
    [],
  );

  return (
    <>
      <FiltroMercadoDropdown
        id="filtro-intencion-mercado"
        etiqueta="Tipo de trabajo"
        estado={intenciones}
        onCambio={onIntenciones}
        opciones={opcionesIntencion}
        ancho="12.5rem"
      />
      <FiltroMercadoDropdown
        id="filtro-razon-mercado"
        etiqueta="Razón del trabajo"
        estado={sintomas}
        onCambio={onSintomas}
        opciones={opcionesSintoma}
        grupos={gruposRazonMercado}
        ancho="12.5rem"
      />
    </>
  );
}

export function parametrosMercadoDesdeFiltros(
  intenciones: FiltroMercadoEstado,
  sintomas: FiltroMercadoEstado,
): { intenciones?: string[]; sintomas?: string[] } {
  const params: { intenciones?: string[]; sintomas?: string[] } = {};
  if (intenciones.modo === "perfil") params.intenciones = ["__perfil__"];
  else if (intenciones.modo === "personalizado" && intenciones.valores.length)
    params.intenciones = intenciones.valores;
  if (sintomas.modo === "perfil") params.sintomas = ["__perfil__"];
  else if (sintomas.modo === "personalizado" && sintomas.valores.length) params.sintomas = sintomas.valores;
  return params;
}

export function leyendaFiltroIntencion(valor: string) {
  return etiquetaCortaIntencion(valor);
}

export function leyendaFiltroSintoma(valor: string) {
  return etiquetaCodigoRazon(valor);
}