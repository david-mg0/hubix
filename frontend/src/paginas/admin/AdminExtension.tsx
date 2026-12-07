import { type FormEvent, useEffect, useState } from "react";
import { FileBarChartIcon } from "lucide-react";
import {
  autorizarConversionAdmin,
  listarConversionesAdmin,
  rechazarConversionAdmin,
  type Conversion,
} from "../../api";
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

export function ConversionesAdmin() {
  const [items, setItems] = useState<Conversion[]>([]);
  const [pendiente, setPendiente] = useState<Conversion | null>(null);
  const [extrasTexto, setExtrasTexto] = useState("");
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState("");

  async function recargar() {
    setItems(await listarConversionesAdmin(true));
  }

  useEffect(() => {
    void recargar().catch((causa) => {
      setError(causa instanceof Error ? causa.message : "No se pudieron cargar las conversiones");
    });
  }, []);

  async function autorizar(conversion: Conversion, extras: string[]) {
    setError("");
    setEnviando(true);
    try {
      await autorizarConversionAdmin(conversion.perfil_proveedor_id, extras);
      setPendiente(null);
      await recargar();
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo autorizar la conversión");
    } finally {
      setEnviando(false);
    }
  }

  async function onAutorizarClick(conversion: Conversion) {
    if (conversion.extras.length === 0) {
      await autorizar(conversion, []);
      return;
    }
    setExtrasTexto(conversion.extras.join(","));
    setPendiente(conversion);
  }

  async function onConfirmarExtras(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault();
    if (!pendiente) return;
    const extras = extrasTexto
      .split(",")
      .map((x) => x.trim())
      .filter(Boolean);
    await autorizar(pendiente, extras);
  }

  if (items.length === 0 && !error) return null;

  return (
    <div className="flex flex-col gap-2 px-6 py-3">
      {error ? (
        <Alert variant="destructive">
          <AlertTitle>Conversiones</AlertTitle>
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      ) : null}
      {items.map((c) => (
        <Alert key={c.perfil_proveedor_id}>
          <FileBarChartIcon />
          <AlertTitle>
            Conversión {c.desde} → {c.hacia}
          </AlertTitle>
          <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
            <span>{c.detalle}</span>
            <span className="flex gap-1">
              <Button type="button" size="sm" onClick={() => void onAutorizarClick(c)} disabled={enviando}>
                Autorizar
              </Button>
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={enviando}
                onClick={() =>
                  rechazarConversionAdmin(c.perfil_proveedor_id)
                    .then(recargar)
                    .catch((causa) => {
                      setError(causa instanceof Error ? causa.message : "No se pudo rechazar la conversión");
                    })
                }
              >
                Rechazar
              </Button>
            </span>
          </AlertDescription>
        </Alert>
      ))}

      <Dialog open={pendiente !== null} onOpenChange={(abierto) => { if (!abierto) setPendiente(null); }}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>IDs extra a eliminar</DialogTitle>
            <DialogDescription>
              Sepáralos por coma. Quedarán fuera del perfil al autorizar la conversión.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={(e) => void onConfirmarExtras(e)}>
            <Field>
              <FieldLabel htmlFor="conv-extras">Identificadores</FieldLabel>
              <Input
                id="conv-extras"
                value={extrasTexto}
                onChange={(e) => setExtrasTexto(e.target.value)}
                autoComplete="off"
              />
            </Field>
            <DialogFooter className="mt-4">
              <Button type="button" variant="outline" onClick={() => setPendiente(null)}>
                Cancelar
              </Button>
              <Button type="submit" disabled={enviando}>
                {enviando ? "Autorizando…" : "Autorizar"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
