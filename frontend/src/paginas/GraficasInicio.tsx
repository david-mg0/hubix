import { dineroMxn } from "../utilidades/formato";
import { Anillo, GraficaArea, type Tono } from "./TableroAdmin";
import "./inicio-graficas.css";

export type DatoBarra = { etiqueta: string; valor: number };
export type DatoDonut = { etiqueta: string; valor: number; tono: Tono };
export type DatoMes = { etiqueta: string; valor: number };

function Cabecera({ titulo, descripcion }: { titulo: string; descripcion: string }) {
  return (
    <header className="card-cab">
      <div className="card-titulos">
        <h2>{titulo}</h2>
        <p>{descripcion}</p>
      </div>
    </header>
  );
}

export function BarrasInicio({
  titulo,
  descripcion,
  datos,
  vacio,
}: {
  titulo: string;
  descripcion: string;
  datos: DatoBarra[];
  vacio: string;
}) {
  const max = Math.max(1, ...datos.map((d) => d.valor));
  return (
    <article className="card">
      <Cabecera titulo={titulo} descripcion={descripcion} />
      {datos.length === 0 ? (
        <p className="vacio">{vacio}</p>
      ) : (
        <div className="lista-barras">
          {datos.map((d, i) => (
            <div className="barra-fila" key={d.etiqueta}>
              <span className="barra-rango">{String(i + 1).padStart(2, "0")}</span>
              <span className="barra-nombre" title={d.etiqueta}>
                {d.etiqueta}
              </span>
              <span className="barra-pista" aria-hidden="true">
                <span className="barra-lleno" style={{ width: `${(d.valor / max) * 100}%` }} />
              </span>
              <strong>{d.valor}</strong>
            </div>
          ))}
        </div>
      )}
    </article>
  );
}

export function DonutInicio({
  titulo,
  descripcion,
  datos,
  vacio,
}: {
  titulo: string;
  descripcion: string;
  datos: DatoDonut[];
  vacio: string;
}) {
  const total = datos.reduce((suma, d) => suma + d.valor, 0);
  return (
    <article className="card">
      <Cabecera titulo={titulo} descripcion={descripcion} />
      {total === 0 ? (
        <p className="vacio">{vacio}</p>
      ) : (
        <div className="franja-cuerpo">
          <Anillo
            centroValor={String(total)}
            centroEtiqueta="servicios"
            segmentos={datos.map((d) => ({ tono: d.tono, valor: d.valor }))}
          />
          <div className="franja-stats">
            {datos.map((d) => (
              <div className="mini-stat" data-tono={d.tono} key={d.etiqueta}>
                <span>{d.etiqueta}</span>
                <strong>{d.valor}</strong>
              </div>
            ))}
          </div>
        </div>
      )}
    </article>
  );
}

export function MesesInicio({
  titulo,
  descripcion,
  datos,
  vacio,
}: {
  titulo: string;
  descripcion: string;
  datos: DatoMes[];
  vacio: string;
}) {
  const total = datos.reduce((suma, d) => suma + d.valor, 0);
  const etiquetas = datos.map((d) => d.etiqueta);
  const serie = datos.map((d) => d.valor);
  return (
    <article className="card">
      <Cabecera titulo={titulo} descripcion={descripcion} />
      {total === 0 ? (
        <p className="vacio">{vacio}</p>
      ) : (
        <GraficaArea
          serie={serie}
          etiquetas={etiquetas}
          tono="acento"
          formato={dineroMxn}
          etiqueta="Ingresos por mes"
          rotuloPunto={(i) => etiquetas[i] ?? ""}
        />
      )}
    </article>
  );
}
