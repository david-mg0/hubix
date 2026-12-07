import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { BrowserRouter } from "react-router-dom";
import { App } from "./App";
import { SesionProvider } from "./sesion";
import { TemaProvider } from "./tema";
import "./index.css";
import "./nexora-diseno.css";
import "./mapa-nexora.css";
import "./responsive.css";

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <BrowserRouter>
      <TemaProvider>
        <SesionProvider>
          <App />
        </SesionProvider>
      </TemaProvider>
    </BrowserRouter>
  </StrictMode>,
);
