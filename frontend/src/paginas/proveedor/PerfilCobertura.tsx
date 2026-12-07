import { useCallback, useEffect, useMemo, useState } from "react";
import {
  editarPerfilProveedorPropio,
  obtenerPerfilProveedorPropio,
  type PerfilProveedorCobertura,
} from "../../api";
import { useSesion } from "../../sesion";
import { CoberturaProveedorCampos, validarCobertura, type CoberturaEstado } from "../../components/CoberturaProveedorCampos";
import { useAdminTopbarTitulo } from "../../admin/AdminTopbar";
import { AvisoLista, CuerpoLista, EstadoLista, VistaLista } from "../../vista-lista/VistaLista";
import { Button } from "@/components/ui/button";
import { Field, FieldGroup, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import "./perfil-cobertura.css";

function aEstado(perfil: PerfilProveedorCobertura): CoberturaEstado {
  return {
    intenciones: [...perfil.intenciones],
    razones: perfil.razones.map((item) => ({ intencion: item.intencion, codigo: item.codigo })),
  };
}

export function PerfilCobertura() {
  const { usuario } = useSesion();
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState("");
  const [aviso, setAviso] = useState("");
  const [nombre, setNombre] = useState("");
  const [descripcion, setDescripcion] = useState("");
  const [cobertura, setCobertura] = useState<CoberturaEstado>({ intenciones: [], razones: [] });
  const puedeEditar =
    usuario?.funcion === "administrativo" || usuario?.funcion === "administrativo_campo";

  useAdminTopbarTitulo("Perfil");

  const recargar = useCallback(async () => {
    const perfil = await obtenerPerfilProveedorPropio();
    setNombre(perfil.nombre_comercial);
    setDescripcion(perfil.descripcion);
    setCobertura(aEstado(perfil));
    setError("");
  }, []);

  useEffect(() => {
    if (!usuario || (usuario.tipo_cuenta !== "empresa" && usuario.tipo_cuenta !== "negocio")) {
      setCargando(false);
      return;
    }
    setCargando(true);
    void recargar()
      .catch((causa) => setError(causa instanceof Error ? causa.message : "No se pudo cargar el perfil"))
      .finally(() => setCargando(false));
  }, [usuario, recargar]);

  const guardar = useCallback(async () => {
    const fallo = validarCobertura(cobertura);
    if (fallo) {
      setError(fallo);
      return;
    }
    setGuardando(true);
    setError("");
    setAviso("");
    try {
      await editarPerfilProveedorPropio({
        nombre_comercial: nombre.trim(),
        descripcion: descripcion.trim(),
        cobertura,
      });
      setAviso("Perfil actualizado.");
    } catch (causa) {
      setError(causa instanceof Error ? causa.message : "No se pudo guardar");
    } finally {
      setGuardando(false);
    }
  }, [cobertura, nombre, descripcion]);

  const accionesGuardar = useMemo(
    () =>
      puedeEditar ? (
        <Button type="button" size="sm" disabled={guardando || cargando} onClick={() => void guardar()}>
          Guardar cambios
        </Button>
      ) : null,
    [puedeEditar, guardando, cargando, guardar],
  );

  if (usuario?.tipo_cuenta !== "empresa" && usuario?.tipo_cuenta !== "negocio") {
    return (
      <VistaLista
        className="vista-perfil-cobertura"
        titulo="Perfil"
        descripcion="Cobertura de trabajo y presentación."
      >
        <CuerpoLista>
          <AvisoLista>Solo cuentas de empresa o negocio pueden editar este perfil.</AvisoLista>
        </CuerpoLista>
      </VistaLista>
    );
  }

  return (
    <VistaLista
      className="vista-perfil-cobertura"
      titulo="Perfil"
      descripcion="Define qué trabajo atiendes; el mercado filtra por tipo de trabajo y síntoma."
      acciones={accionesGuardar}
    >
      {error ? <AvisoLista tono="error">{error}</AvisoLista> : null}
      {!error && aviso ? <AvisoLista tono="ok">{aviso}</AvisoLista> : null}
      <CuerpoLista>
        {cargando ? (
          <EstadoLista variante="carga">Cargando perfil</EstadoLista>
        ) : (
          <div
            className="perfil-cobertura-columnas"
            data-solo-lectura={!puedeEditar ? "true" : undefined}
          >
            <div className="perfil-cobertura-col perfil-cobertura-identidad">
              <header className="perfil-cobertura-bloque-cabecera">
                <h2 className="perfil-cobertura-bloque-titulo">Identidad ante el mercado</h2>
                <p className="perfil-cobertura-bloque-desc">
                  Nombre y presentación que verán los clientes al cotizar contigo.
                </p>
              </header>
              <FieldGroup className="gap-4">
                <Field>
                  <FieldLabel htmlFor="perfil-nombre">Nombre comercial o razón social</FieldLabel>
                  <Input
                    id="perfil-nombre"
                    value={nombre}
                    readOnly={!puedeEditar}
                    onChange={(e) => setNombre(e.target.value)}
                  />
                </Field>
                <Field>
                  <FieldLabel htmlFor="perfil-descripcion">Presentación</FieldLabel>
                  <Textarea
                    id="perfil-descripcion"
                    rows={5}
                    value={descripcion}
                    readOnly={!puedeEditar}
                    onChange={(e) => setDescripcion(e.target.value)}
                  />
                </Field>
              </FieldGroup>
            </div>

            <div
              className={`perfil-cobertura-col perfil-cobertura-cobertura${!puedeEditar ? " perfil-cobertura-lectura" : ""}`}
            >
              <header className="perfil-cobertura-bloque-cabecera">
                <h2 className="perfil-cobertura-bloque-titulo">Cobertura de trabajo</h2>
                <p className="perfil-cobertura-bloque-desc">
                  El mercado y las solicitudes filtran por tipo de trabajo y por síntoma o encargo.
                </p>
              </header>
              {!puedeEditar ? (
                <AvisoLista>Solo el administrativo del perfil puede cambiar la cobertura.</AvisoLista>
              ) : null}
              <CoberturaProveedorCampos
                valor={cobertura}
                onChange={setCobertura}
                idPrefijo="perfil"
                soloLectura={!puedeEditar}
                className="perfil-cobertura-campos"
                classNameIntenciones="perfil-cobertura-tipos"
                classNameRazones="perfil-cobertura-sintomas"
                grillaClassName="perfil-cobertura-grilla"
              />
            </div>
          </div>
        )}
      </CuerpoLista>
    </VistaLista>
  );
}