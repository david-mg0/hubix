import { type FormEvent, useEffect, useState } from "react";
import {
  consultarTarifasAdmin,
  editarAlquilerTarifaAdmin,
  editarTramoTarifaAdmin,
  type TarifaTramo,
  type Tarifas,
} from "../../api";
import { dineroMxn } from "../../utilidades/formato";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Field, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";

function porcentajeEditable(valor: string): string {
  const n = Number(valor);
  if (Number.isNaN(n)) return valor;
  return String(n);
}

/** Devuelve el porcentaje con dos decimales, o null si no cabe en 0–100. */
function normalizarPorcentaje(texto: string): string | null {
  const limpio = texto.trim().replace(",", ".");
  if (!/^\d+(\.\d{1,2})?$/.test(limpio)) return null;
  const n = Number(limpio);
  if (n < 0 || n > 100) return null;
  return n.toFixed(2);
}

function etiquetaRango(tramo: TarifaTramo): string {
  if (tramo.costo_hasta_mxn == null) return `Desde ${dineroMxn(tramo.costo_desde_mxn)}`;
  return `${dineroMxn(tramo.costo_desde_mxn)} a ${dineroMxn(tramo.costo_hasta_mxn)}`;
}

export function DialogoTarifaAlquiler({
  abierto,
  onCerrar,
  onGuardado,
}: {
  abierto: boolean;
  onCerrar: () => void;
  onGuardado: (porcentaje: string) => void;
}) {
  const [porcentaje, setPorcentaje] = useState("");
  const [cargando, setCargando] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (!abierto) return;
    let vivo = true;
    setCargando(true);
    setError("");
    consultarTarifasAdmin()
      .then((tarifas) => {
        if (!vivo) return;
        if (!tarifas.alquiler) {
          setError("No hay tarifa de alquiler configurada.");
          setPorcentaje("");
          return;
        }
        setPorcentaje(porcentajeEditable(tarifas.alquiler.porcentaje_n));
      })
      .catch((causa) => {
        if (vivo) setError(causa instanceof Error ? causa.message : "No se pudo cargar la tarifa");
      })
      .finally(() => {
        if (vivo) setCargando(false);
      });
    return () => {
      vivo = false;
    };
  }, [abierto]);

  async function onGuardar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    if (enviando) return;
    const normalizado = normalizarPorcentaje(porcentaje);
    if (normalizado === null) {
      setError("Escribe un porcentaje entre 0 y 100, con hasta dos decimales.");
      return;
    }
    setEnviando(true);
    setError("");
    try {
      await editarAlquilerTarifaAdmin(normalizado);
      onGuardado(normalizado);
      onCerrar();
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo guardar la tarifa");
    } finally {
      setEnviando(false);
    }
  }

  return (
    <Dialog open={abierto} onOpenChange={(sigue) => { if (!sigue) onCerrar(); }}>
      <DialogContent className="sm:max-w-md" showCloseButton>
        <DialogHeader>
          <DialogTitle>Tarifa N %</DialogTitle>
          <DialogDescription>
            Porcentaje del alquiler de ESP32. Los cobros ya registrados no cambian.
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={(e) => void onGuardar(e)}>
          <Field>
            <FieldLabel htmlFor="tarifa-n">Porcentaje N</FieldLabel>
            <Input
              id="tarifa-n"
              inputMode="decimal"
              value={porcentaje}
              onChange={(e) => setPorcentaje(e.target.value)}
              disabled={cargando || enviando}
              required
              autoComplete="off"
              aria-describedby="tarifa-n-ayuda"
            />
            <p id="tarifa-n-ayuda" className="text-muted-foreground mt-1 text-xs">
              De 0 a 100. Se aplica a los alquileres que se registren después de guardar.
            </p>
          </Field>
          {error ? (
            <Alert variant="destructive" className="mt-3">
              <AlertTitle>Tarifa N %</AlertTitle>
              <AlertDescription>{error}</AlertDescription>
            </Alert>
          ) : null}
          <DialogFooter className="mt-4">
            <Button type="button" variant="outline" onClick={onCerrar} disabled={enviando}>
              Cancelar
            </Button>
            <Button type="submit" disabled={cargando || enviando || porcentaje.trim() === ""}>
              {enviando ? "Guardando…" : "Guardar"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

export function DialogoTarifasTramo({
  abierto,
  onCerrar,
  onGuardado,
}: {
  abierto: boolean;
  onCerrar: () => void;
  onGuardado: () => void;
}) {
  const [tramos, setTramos] = useState<TarifaTramo[]>([]);
  const [porcentajes, setPorcentajes] = useState<Record<string, string>>({});
  const [cargando, setCargando] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (!abierto) return;
    let vivo = true;
    setCargando(true);
    setError("");
    consultarTarifasAdmin()
      .then((tarifas) => {
        if (!vivo) return;
        aplicarTramos(tarifas);
      })
      .catch((causa) => {
        if (vivo) setError(causa instanceof Error ? causa.message : "No se pudieron cargar las tarifas");
      })
      .finally(() => {
        if (vivo) setCargando(false);
      });
    return () => {
      vivo = false;
    };
  }, [abierto]);

  function aplicarTramos(tarifas: Tarifas) {
    setTramos(tarifas.tramos);
    setPorcentajes(
      Object.fromEntries(tarifas.tramos.map((tramo) => [tramo.id, porcentajeEditable(tramo.porcentaje)])),
    );
  }

  async function onGuardar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    if (enviando) return;
    const cambios: { id: string; porcentaje: string }[] = [];
    for (const tramo of tramos) {
      const texto = porcentajes[tramo.id] ?? "";
      const normalizado = normalizarPorcentaje(texto);
      if (normalizado === null) {
        setError(`«${etiquetaRango(tramo)}» necesita un porcentaje entre 0 y 100, con hasta dos decimales.`);
        return;
      }
      if (normalizado !== Number(tramo.porcentaje).toFixed(2)) {
        cambios.push({ id: tramo.id, porcentaje: normalizado });
      }
    }
    if (cambios.length === 0) {
      onCerrar();
      return;
    }
    setEnviando(true);
    setError("");
    try {
      let ultimo: Tarifas | null = null;
      for (const cambio of cambios) {
        ultimo = await editarTramoTarifaAdmin(cambio);
      }
      if (ultimo) aplicarTramos(ultimo);
      onGuardado();
      onCerrar();
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudieron guardar las tarifas");
    } finally {
      setEnviando(false);
    }
  }

  return (
    <Dialog open={abierto} onOpenChange={(sigue) => { if (!sigue) onCerrar(); }}>
      <DialogContent className="sm:max-w-md" showCloseButton>
        <DialogHeader>
          <DialogTitle>Tarifas por rango de monto</DialogTitle>
          <DialogDescription>
            Comisión al cerrar un servicio, según el costo de la cotización. Lo ya contabilizado no se recalcula.
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={(e) => void onGuardar(e)}>
          {cargando ? (
            <p className="text-muted-foreground text-sm">Cargando tarifas</p>
          ) : tramos.length === 0 ? (
            <p className="text-sm">No hay tramos de tarifa.</p>
          ) : (
            <ul className="flex flex-col gap-3">
              {tramos.map((tramo) => (
                <li key={tramo.id} className="flex items-center justify-between gap-3">
                  <FieldLabel htmlFor={`tarifa-tramo-${tramo.id}`} className="min-w-0 flex-1">
                    {etiquetaRango(tramo)}
                  </FieldLabel>
                  <Input
                    id={`tarifa-tramo-${tramo.id}`}
                    className="w-24"
                    inputMode="decimal"
                    value={porcentajes[tramo.id] ?? ""}
                    onChange={(e) =>
                      setPorcentajes((previos) => ({ ...previos, [tramo.id]: e.target.value }))
                    }
                    disabled={enviando}
                    required
                    autoComplete="off"
                    aria-label={`Porcentaje para ${etiquetaRango(tramo)}`}
                  />
                </li>
              ))}
            </ul>
          )}
          {error ? (
            <Alert variant="destructive" className="mt-3">
              <AlertTitle>Tarifas por monto</AlertTitle>
              <AlertDescription>{error}</AlertDescription>
            </Alert>
          ) : null}
          <DialogFooter className="mt-4">
            <Button type="button" variant="outline" onClick={onCerrar} disabled={enviando}>
              Cancelar
            </Button>
            <Button type="submit" disabled={cargando || enviando || tramos.length === 0}>
              {enviando ? "Guardando…" : "Guardar"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
