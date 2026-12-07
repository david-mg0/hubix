import { useEffect, useRef, useState } from "react";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
<<<<<<< HEAD
=======
import { geocodificarDireccion } from "../api";
import { contenidoTexto } from "../utilidades/leafletTexto";
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b

const TIJUANA: L.LatLngExpression = [32.5149, -117.0382];
const TESELA = "https://tile.openstreetmap.org/{z}/{x}/{y}.png";
const ATRIBUCION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

type Punto = { lat: number; lng: number };

const COLONIA_COORDS: Record<string, [number, number]> = {
  "playas de tijuana": [32.5305, -117.1173],
  "otay constituyentes": [32.5476, -116.938],
  "zona centro": [32.5149, -117.0382],
  "zona río": [32.5301, -117.0198],
  "zona rio": [32.5301, -117.0198],
  "la mesa": [32.5024, -116.9782],
};

const CP_COORDS: Record<string, [number, number]> = {
  "22504": [32.5305, -117.1173],
  "22457": [32.5476, -116.938],
  "22000": [32.5149, -117.0382],
  "22010": [32.5301, -117.0198],
  "22650": [32.5024, -116.9782],
};

function puntoLocal(direccion: string): Punto | null {
  const texto = direccion.toLowerCase();
  for (const [colonia, [lat, lng]] of Object.entries(COLONIA_COORDS)) {
    if (texto.includes(colonia)) return { lat, lng };
  }
  for (const [cp, [lat, lng]] of Object.entries(CP_COORDS)) {
    if (texto.includes(cp)) return { lat, lng };
  }
  return null;
}

export function MapaCaso({
  direccion,
  lat,
  lng,
<<<<<<< HEAD
=======
  ilustrativo = false,
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
}: {
  direccion: string;
  lat?: number | string | null;
  lng?: number | string | null;
<<<<<<< HEAD
=======
  /** Sin zoom ni teclado: el mapa es ilustración, no un widget anidado. */
  ilustrativo?: boolean;
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
}) {
  const contenedor = useRef<HTMLDivElement>(null);
  const mapa = useRef<L.Map | null>(null);
  const marcador = useRef<L.Marker | null>(null);
  const [punto, setPunto] = useState<Punto | null>(() => {
    const la = Number(lat);
    const ln = Number(lng);
    return Number.isFinite(la) && Number.isFinite(ln) && la !== 0 && ln !== 0 ? { lat: la, lng: ln } : null;
  });
  const [nota, setNota] = useState(punto ? "Ubicación registrada." : "Buscando la dirección…");
  const buscado = useRef(Boolean(punto));

  useEffect(() => {
    if (punto || buscado.current) return;
    buscado.current = true;
    if (!direccion || direccion === "Sin ubicación registrada") {
      setPunto({ lat: 32.5149, lng: -117.0382 });
      setNota("Sin dirección registrada; se muestra Tijuana.");
      return;
    }
    const local = puntoLocal(direccion);
    if (local) {
      setPunto(local);
      setNota("Ubicación aproximada según la colonia o el código postal.");
      return;
    }
    let activo = true;
    const control = new AbortController();
    const timeout = window.setTimeout(() => control.abort(), 6000);
    async function buscar() {
      try {
<<<<<<< HEAD
        const url = new URL("https://nominatim.openstreetmap.org/search");
        url.searchParams.set("format", "jsonv2");
        url.searchParams.set("limit", "1");
        url.searchParams.set("q", direccion);
        const respuesta = await fetch(url.toString(), {
          headers: { Accept: "application/json" },
          signal: control.signal,
        });
        if (!respuesta.ok) throw new Error();
        const datos = (await respuesta.json()) as Array<{ lat: string; lon: string }>;
        if (!activo) return;
        if (datos[0]) {
          setPunto({ lat: Number(datos[0].lat), lng: Number(datos[0].lon) });
=======
        const datos = await geocodificarDireccion(direccion, { signal: control.signal });
        if (!activo) return;
        if (datos.latitud != null && datos.longitud != null) {
          setPunto({ lat: datos.latitud, lng: datos.longitud });
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
          setNota("Ubicación aproximada según la dirección.");
        } else {
          setPunto({ lat: 32.5149, lng: -117.0382 });
          setNota("No se encontró la dirección exacta; se muestra Tijuana.");
        }
      } catch {
        if (!activo) return;
        setPunto({ lat: 32.5149, lng: -117.0382 });
        setNota("No se pudo geocodificar la dirección; se muestra Tijuana.");
      } finally {
        window.clearTimeout(timeout);
      }
    }
    void buscar();
    return () => {
      activo = false;
      control.abort();
      window.clearTimeout(timeout);
    };
  }, [punto, direccion]);

  useEffect(() => {
    if (!contenedor.current || mapa.current) return;
    const instancia = L.map(contenedor.current, {
      center: TIJUANA,
      zoom: 12,
<<<<<<< HEAD
      zoomControl: true,
      attributionControl: true,
    });
    L.tileLayer(TESELA, { attribution: ATRIBUCION, maxZoom: 19 }).addTo(instancia);
=======
      zoomControl: !ilustrativo,
      attributionControl: !ilustrativo,
      dragging: !ilustrativo,
      keyboard: !ilustrativo,
      scrollWheelZoom: !ilustrativo,
      doubleClickZoom: !ilustrativo,
      boxZoom: !ilustrativo,
      touchZoom: !ilustrativo,
    });
    L.tileLayer(TESELA, { attribution: ATRIBUCION, maxZoom: 19 }).addTo(instancia);
    if (ilustrativo) {
      instancia.getContainer().tabIndex = -1;
      instancia.getContainer().setAttribute("aria-hidden", "true");
    }
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
    mapa.current = instancia;

    const resize = () => instancia.invalidateSize();
    const observer = new ResizeObserver(resize);
    observer.observe(contenedor.current);
    const t = window.setTimeout(resize, 80);

    return () => {
      window.clearTimeout(t);
      observer.disconnect();
      instancia.remove();
      mapa.current = null;
      marcador.current = null;
    };
<<<<<<< HEAD
  }, []);
=======
  }, [ilustrativo]);
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b

  useEffect(() => {
    const instancia = mapa.current;
    if (!instancia || !punto) return;
    if (marcador.current) marcador.current.remove();
<<<<<<< HEAD
    const m = L.marker([punto.lat, punto.lng], { icon: pinIcon() }).addTo(instancia);
    m.bindPopup(direccion || "Ubicación del servicio").openPopup();
    marcador.current = m;
    instancia.flyTo([punto.lat, punto.lng], 15, { duration: 0.45 });
  }, [punto, direccion]);

  return (
    <div className="mapa-caso-envoltura">
      <div ref={contenedor} className="mapa-caso" role="img" aria-label="Mapa de la ubicación del servicio" />
=======
    const m = L.marker([punto.lat, punto.lng], {
      icon: pinIcon(),
      keyboard: !ilustrativo,
      interactive: !ilustrativo,
    }).addTo(instancia);
    if (!ilustrativo) {
      m.bindPopup(contenidoTexto(direccion || "Ubicación del servicio")).openPopup();
    }
    marcador.current = m;
    instancia.flyTo([punto.lat, punto.lng], 15, { duration: 0.45 });
  }, [punto, direccion, ilustrativo]);

  return (
    <div className="mapa-caso-envoltura">
      <div
        ref={contenedor}
        className="mapa-caso"
        role={ilustrativo ? undefined : "region"}
        aria-label={ilustrativo ? undefined : "Mapa de la ubicación del servicio"}
      />
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
      <p className="mapa-caso-nota">{nota}</p>
    </div>
  );
}

function pinIcon(): L.DivIcon {
  return L.divIcon({
<<<<<<< HEAD
    className: "",
    iconSize: [26, 26],
    iconAnchor: [13, 26],
    html: `<span style="display:block;width:26px;height:26px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);background:#306998;border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.45);"></span>`,
=======
    className: "nx-pin-wrap",
    iconSize: [26, 26],
    iconAnchor: [13, 26],
    html: `<span class="nx-pin"></span>`,
>>>>>>> 2292969e032026aaf1771a69c05b6b40329c1e8b
  });
}
