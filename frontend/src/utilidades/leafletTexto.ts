/** Contenido Leaflet como texto, sin parsear HTML (evita XSS en popup/tooltip). */
export function contenidoTexto(texto: string): HTMLElement {
  const nodo = document.createElement("div");
  nodo.textContent = texto;
  return nodo;
}
