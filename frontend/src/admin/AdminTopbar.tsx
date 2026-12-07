import {
  createContext,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";

type AdminTopbarContextValue = {
  acciones: ReactNode;
  setAcciones: (node: ReactNode) => void;
  volver: ReactNode;
  setVolver: (node: ReactNode) => void;
  titulo: string | null;
  setTitulo: (titulo: string | null) => void;
  subtitulo: string | null;
  setSubtitulo: (subtitulo: string | null) => void;
  centro: ReactNode;
  setCentro: (node: ReactNode) => void;
};

const AdminTopbarContext = createContext<AdminTopbarContextValue | null>(null);
/** Solo el setter (estable): quien lo consume no se re-renderiza cuando cambian las acciones. */
const AdminTopbarSetterContext = createContext<((node: ReactNode) => void) | null>(null);

/** true dentro de AdminShell (listas admin pueden usar BarraScroll). */
export function useEnAdminShell(): boolean {
  return useContext(AdminTopbarSetterContext) !== null;
}

export function AdminTopbarProvider({ children }: { children: ReactNode }) {
  const [acciones, setAcciones] = useState<ReactNode>(null);
  const [volver, setVolver] = useState<ReactNode>(null);
  const [titulo, setTitulo] = useState<string | null>(null);
  const [subtitulo, setSubtitulo] = useState<string | null>(null);
  const [centro, setCentro] = useState<ReactNode>(null);
  const value = useMemo(
    () => ({
      acciones,
      setAcciones,
      volver,
      setVolver,
      titulo,
      setTitulo,
      subtitulo,
      setSubtitulo,
      centro,
      setCentro,
    }),
    [acciones, volver, titulo, subtitulo, centro],
  );
  return (
    <AdminTopbarSetterContext.Provider value={setAcciones}>
      <AdminTopbarContext.Provider value={value}>{children}</AdminTopbarContext.Provider>
    </AdminTopbarSetterContext.Provider>
  );
}

function useAdminTopbarCtx() {
  const ctx = useContext(AdminTopbarContext);
  if (!ctx) {
    throw new Error("Los hooks de topbar deben usarse dentro de AdminShell");
  }
  return ctx;
}

export function AdminTopbarIzq({ lugarPorDefecto }: { lugarPorDefecto: string }) {
  const ctx = useContext(AdminTopbarContext);
  const hayVolver = Boolean(ctx?.volver);
  const lugar = ctx?.titulo ?? (hayVolver ? null : lugarPorDefecto);
  const subtitulo = ctx?.subtitulo ?? null;
  return (
    <>
      {hayVolver ? <div className="admin-topbar-volver">{ctx?.volver}</div> : null}
      {lugar ? (
        <div className="admin-topbar-lugar-bloque">
          <h1 className="admin-topbar-lugar">{lugar}</h1>
          {subtitulo ? <p className="admin-topbar-sub">{subtitulo}</p> : null}
        </div>
      ) : null}
    </>
  );
}

export function AdminTopbarAcciones() {
  const ctx = useContext(AdminTopbarContext);
  if (!ctx?.acciones) return null;
  return <div className="admin-topbar-der">{ctx.acciones}</div>;
}

export function AdminTopbarCentro() {
  const ctx = useContext(AdminTopbarContext);
  if (!ctx?.centro) return null;
  return <div className="admin-topbar-centro">{ctx.centro}</div>;
}

/** Coloca acciones en la topbar del admin hasta salir de la vista. */
export function useAdminTopbarAcciones(acciones: ReactNode) {
  const { setAcciones } = useAdminTopbarCtx();
  useEffect(() => {
    setAcciones(acciones);
    return () => setAcciones(null);
  }, [acciones, setAcciones]);
}

/**
 * Como useAdminTopbarAcciones, pero tolera vivir fuera de AdminShell.
 * Devuelve true si las acciones quedaron en la topbar del admin.
 */
export function useAccionesEnTopbar(acciones: ReactNode): boolean {
  const setAcciones = useContext(AdminTopbarSetterContext);
  useEffect(() => {
    if (!setAcciones) return;
    setAcciones(acciones);
    return () => setAcciones(null);
  }, [acciones, setAcciones]);
  return setAcciones !== null;
}

/** Solo el título contextual en la topbar (p. ej. panel de control o inicio por rol). */
export function useAdminTopbarTitulo(titulo: string) {
  const { setTitulo } = useAdminTopbarCtx();
  useEffect(() => {
    setTitulo(titulo);
    return () => setTitulo(null);
  }, [titulo, setTitulo]);
}

/** Línea de trabajo bajo el título del módulo. No falla fuera del shell. */
export function useAdminTopbarSubtitulo(subtitulo: string | null) {
  const ctx = useContext(AdminTopbarContext);
  useEffect(() => {
    if (!ctx) return;
    ctx.setSubtitulo(subtitulo);
    return () => ctx.setSubtitulo(null);
  }, [subtitulo, ctx]);
}

/** Enlace de retorno y título contextual en la topbar (p. ej. ficha de usuario). */
export function useAdminTopbarContexto({
  volver,
  titulo,
  centro,
}: {
  volver: ReactNode;
  titulo?: string | null;
  centro?: ReactNode;
}) {
  const { setVolver, setTitulo, setCentro } = useAdminTopbarCtx();
  useEffect(() => {
    setVolver(volver);
    setTitulo(titulo ?? null);
    setCentro(centro ?? null);
    return () => {
      setVolver(null);
      setTitulo(null);
      setCentro(null);
    };
  }, [volver, titulo, centro, setVolver, setTitulo, setCentro]);
}