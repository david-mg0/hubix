import { useEffect, useRef, useState } from "react";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import { geocodificarReversa } from "../../api";

export type PuntoMapa = { lat: number; lng: number };

export type DireccionMapa = {
  calle: string;
  colonia: string;
  ciudad: string;
  estado: string;
  cp: string;
};

const TIJUANA: L.LatLngExpression = [32.5149, -117.0382];
const TESELA = "https://tile.openstreetmap.org/{z}/{x}/{y}.png";
const ATRIBUCION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

export function MapaUbicacion({
  onSeleccionar,
  activo = true,
}: {
  onSeleccionar: (punto: PuntoMapa, direccion: DireccionMapa | null) => void;
  activo?: boolean;
}) {
  const contenedor = useRef<HTMLDivElement>(null);
  const mapa = useRef<L.Map | null>(null);
  const marcador = useRef<L.Marker | null>(null);
  const onSeleccionarRef = useRef(onSeleccionar);
  onSeleccionarRef.current = onSeleccionar;
  const [punto, setPunto] = useState<PuntoMapa | null>(null);
  const [aviso, setAviso] = useState("Toca cualquier punto del mapa para colocar la ubicación.");
  const colocarRef = useRef<(p: PuntoMapa) => void>(() => {});
  const solicitudActual = useRef(0);

  async function geocodificar(p: PuntoMapa): Promise<DireccionMapa | null> {
    try {
      const datos = await geocodificarReversa(p.lat, p.lng);
      if (!datos.calle && !datos.colonia && !datos.ciudad && !datos.codigo_postal && !datos.estado) {
        return null;
      }
      return {
        calle: datos.calle,
        colonia: datos.colonia,
        ciudad: datos.ciudad,
        estado: datos.estado,
        cp: datos.codigo_postal,
      };
    } catch {
      return null;
    }
  }

  async function colocar(p: PuntoMapa) {
    const solicitud = ++solicitudActual.current;
    setPunto(p);
    setAviso("Buscando la dirección de ese punto…");
    const instancia = mapa.current;
    if (instancia) {
      if (marcador.current) {
        marcador.current.setLatLng([p.lat, p.lng]);
      } else {
        const m = L.marker([p.lat, p.lng], { draggable: true, icon: pinIcon() }).addTo(instancia);
        m.on("dragend", () => {
          const pos = m.getLatLng();
          void colocarRef.current({ lat: pos.lat, lng: pos.lng });
        });
        marcador.current = m;
      }
    }
    const direccion = await geocodificar(p);
    if (solicitud !== solicitudActual.current) return;
    onSeleccionarRef.current(p, direccion);
    setAviso(
      direccion
        ? "Dirección autocompletada. Revísala y ajusta calle/número si hace falta."
        : "No se pudo autocompletar la dirección; escríbela manualmente.",
    );
  }
  colocarRef.current = colocar;

  useEffect(() => {
    if (!contenedor.current || mapa.current) return;
    const instancia = L.map(contenedor.current, {
      center: TIJUANA,
      zoom: 12,
      zoomControl: true,
      attributionControl: true,
    });
    L.tileLayer(TESELA, { attribution: ATRIBUCION, maxZoom: 19 }).addTo(instancia);
    instancia.on("click", (e: L.LeafletMouseEvent) => {
      void colocarRef.current({ lat: e.latlng.lat, lng: e.latlng.lng });
    });
    mapa.current = instancia;

    const resize = () => instancia.invalidateSize();
    const observer = new ResizeObserver(resize);
    observer.observe(contenedor.current);
    const t = window.setTimeout(resize, 80);

    return () => {
      window.clearTimeout(t);
      observer.disconnect();
      instancia.off("click");
      instancia.remove();
      mapa.current = null;
      marcador.current = null;
    };
  }, []);

  useEffect(() => {
    if (!activo) return;
    let n = 0;
    const id = window.setInterval(() => {
      mapa.current?.invalidateSize();
      if (++n >= 10) window.clearInterval(id);
    }, 80);
    return () => window.clearInterval(id);
  }, [activo]);

  function usarMiUbicacion() {
    if (!navigator.geolocation) {
      setAviso("Tu navegador no permite geolocalización; toca el mapa.");
      return;
    }
    setAviso("Obteniendo tu ubicación…");
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const p = { lat: pos.coords.latitude, lng: pos.coords.longitude };
        mapa.current?.flyTo([p.lat, p.lng], 15, { duration: 0.45 });
        void colocar(p);
      },
      () => setAviso("No se pudo obtener tu ubicación; toca el mapa para colocarla."),
      { enableHighAccuracy: true, timeout: 8000 },
    );
  }

  function quitar() {
    solicitudActual.current += 1;
    if (marcador.current) {
      marcador.current.remove();
      marcador.current = null;
    }
    setPunto(null);
    setAviso("Toca cualquier punto del mapa para colocar la ubicación.");
  }

  return (
    <div className="mapa-ubicacion-envoltura">
      <div
        ref={contenedor}
        className="mapa-ubicacion"
        role="region"
        aria-label="Mapa para elegir la ubicación del servicio"
      />
      <div className="mapa-ubicacion-acciones">
        <button type="button" data-slot="mapa-accion" onClick={usarMiUbicacion}>
          Mi ubicación
        </button>
        {punto ? (
          <button type="button" data-slot="mapa-accion" onClick={quitar}>
            Quitar punto
          </button>
        ) : null}
      </div>
      <p className="mapa-ubicacion-pie">
        {punto ? `Punto: ${punto.lat.toFixed(5)}, ${punto.lng.toFixed(5)} · ` : ""}
        {aviso}
      </p>
    </div>
  );
}

function pinIcon(): L.DivIcon {
  return L.divIcon({
    className: "nx-pin-wrap",
    iconSize: [26, 26],
    iconAnchor: [13, 26],
    html: `<span class="nx-pin"></span>`,
  });
}
