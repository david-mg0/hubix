import { Navigate, Route, Routes } from "react-router-dom";
import { Marco } from "./Marco";
import { SoloAdministrador } from "./SoloAdministrador";
import { SoloLugar } from "./SoloLugar";
import { Inicio } from "./paginas/Inicio";
import { Login } from "./paginas/Login";
import { RecuperarContrasena } from "./paginas/RecuperarContrasena";
import { TrabajosAdmin } from "./paginas/TrabajosAdmin";
import { DetalleTrabajoAdmin } from "./paginas/DetalleTrabajoAdmin";
import { UsuariosAdmin } from "./paginas/UsuariosAdmin";
import { DetalleUsuarioAdmin } from "./paginas/DetalleUsuarioAdmin";
import { SolicitudesCliente } from "./paginas/cliente/SolicitudesCliente";
import { DetalleSolicitudCliente, RedirigirServicioACaso } from "./paginas/cliente/DetalleSolicitudCliente";
import { EquiposCliente } from "./paginas/cliente/ServiciosCliente";
import { SolicitudesProveedor } from "./paginas/proveedor/SolicitudesProveedor";
import { RedirigirHistorialATrabajo, ServiciosProveedor } from "./paginas/proveedor/ServiciosProveedor";
import { EquipoProveedor } from "./paginas/proveedor/EmpresaPerfil";
import { PerfilCobertura } from "./paginas/proveedor/PerfilCobertura";
import { DispositivosAdmin } from "./paginas/admin/AdminExtension";
import { AuditoriaAdmin } from "./paginas/admin/AuditoriaAdmin";
import { MetricasAdmin } from "./paginas/admin/MetricasAdmin";
import { MetricasProveedor } from "./paginas/proveedor/MetricasProveedor";

export function App() {
  return (
    <Routes>
      <Route element={<Marco />}>
        <Route path="/" element={<Login />} />
        <Route path="/recuperar" element={<RecuperarContrasena />} />
        <Route path="/inicio" element={<Inicio />} />

        <Route path="/cliente/trabajos" element={<SoloLugar lugares={["cliente"]}><SolicitudesCliente /></SoloLugar>} />
        <Route path="/cliente/solicitudes" element={<Navigate to="/cliente/trabajos" replace />} />
        <Route path="/cliente/solicitudes/:solicitudId" element={<SoloLugar lugares={["cliente"]}><DetalleSolicitudCliente /></SoloLugar>} />
        <Route path="/cliente/servicios" element={<Navigate to="/cliente/trabajos?etapa=servicio" replace />} />
        <Route path="/cliente/servicios/:servicioId" element={<SoloLugar lugares={["cliente"]}><RedirigirServicioACaso /></SoloLugar>} />
        <Route path="/cliente/historial" element={<Navigate to="/cliente/trabajos?etapa=historial" replace />} />
        <Route path="/cliente/historial/:servicioId" element={<SoloLugar lugares={["cliente"]}><RedirigirServicioACaso /></SoloLugar>} />
        <Route path="/cliente/equipos" element={<SoloLugar lugares={["cliente"]}><EquiposCliente /></SoloLugar>} />
        <Route path="/cliente/reportes" element={<Navigate to="/inicio" replace />} />

        <Route path="/proveedor/solicitudes" element={<SoloLugar lugares={["administrativo"]}><SolicitudesProveedor /></SoloLugar>} />
        <Route path="/proveedor/metricas" element={<SoloLugar lugares={["administrativo"]}><MetricasProveedor /></SoloLugar>} />
        <Route path="/proveedor/servicios" element={<Navigate to="/proveedor/trabajos" replace />} />
        <Route path="/proveedor/trabajos" element={<SoloLugar lugares={["administrativo", "tecnico"]}><ServiciosProveedor /></SoloLugar>} />
        <Route path="/proveedor/trabajos/solicitudes/:solicitudId" element={<SoloLugar lugares={["administrativo", "tecnico"]}><DetalleSolicitudCliente /></SoloLugar>} />
        <Route path="/proveedor/trabajos/:servicioId" element={<SoloLugar lugares={["administrativo", "tecnico"]}><ServiciosProveedor /></SoloLugar>} />
        <Route path="/proveedor/servicios/:servicioId" element={<Navigate to="/proveedor/trabajos" replace />} />
        <Route path="/proveedor/captura" element={<Navigate to="/inicio" replace />} />
        <Route path="/proveedor/historial" element={<Navigate to="/proveedor/trabajos" replace />} />
        <Route path="/proveedor/historial/:servicioId" element={<RedirigirHistorialATrabajo />} />
        <Route path="/proveedor/equipo" element={<SoloLugar lugares={["administrativo"]}><EquipoProveedor /></SoloLugar>} />
        <Route
          path="/proveedor/perfil"
          element={
            <SoloLugar lugares={["administrativo", "tecnico"]}>
              <PerfilCobertura />
            </SoloLugar>
          }
        />
        <Route path="/proveedor/mapa" element={<Navigate to="/proveedor/solicitudes" replace />} />

        <Route path="/admin/clientes" element={<Navigate to="/admin/usuarios/clientes" replace />} />
        <Route path="/admin/proveedores" element={<Navigate to="/admin/usuarios/empresas" replace />} />
        <Route path="/admin/sanciones" element={<Navigate to="/admin/usuarios/empresas" replace />} />
        <Route path="/admin/solicitudes" element={<Navigate to="/admin/trabajos" replace />} />
        <Route path="/admin/cotizaciones" element={<Navigate to="/admin/trabajos" replace />} />
        <Route path="/admin/servicios" element={<Navigate to="/admin/trabajos" replace />} />
        <Route path="/admin/calificaciones" element={<Navigate to="/admin/trabajos" replace />} />
        <Route path="/admin/reclamaciones" element={<Navigate to="/admin/trabajos" replace />} />
        <Route
          path="/admin/usuarios/clientes"
          element={
            <SoloAdministrador>
              <UsuariosAdmin />
            </SoloAdministrador>
          }
        />
        <Route path="/admin/usuarios/negocio" element={<Navigate to="/admin/usuarios/empresas" replace />} />
        <Route
          path="/admin/usuarios/negocios"
          element={
            <SoloAdministrador>
              <UsuariosAdmin />
            </SoloAdministrador>
          }
        />
        <Route
          path="/admin/usuarios/empresas"
          element={
            <SoloAdministrador>
              <UsuariosAdmin />
            </SoloAdministrador>
          }
        />
        <Route
          path="/admin/usuarios/administradores"
          element={
            <SoloAdministrador>
              <UsuariosAdmin />
            </SoloAdministrador>
          }
        />
        <Route path="/admin/usuarios" element={<Navigate to="/admin/usuarios/negocios" replace />} />
        <Route
          path="/admin/usuarios/:usuarioId"
          element={
            <SoloAdministrador>
              <DetalleUsuarioAdmin />
            </SoloAdministrador>
          }
        />
        <Route
          path="/admin/trabajos"
          element={
            <SoloAdministrador>
              <TrabajosAdmin />
            </SoloAdministrador>
          }
        />
        <Route
          path="/admin/trabajos/:solicitudId"
          element={
            <SoloAdministrador>
              <DetalleTrabajoAdmin />
            </SoloAdministrador>
          }
        />
        <Route
          path="/admin/metricas"
          element={
            <SoloAdministrador>
              <MetricasAdmin />
            </SoloAdministrador>
          }
        />
        <Route path="/admin/reportes" element={<Navigate to="/admin/metricas" replace />} />
        <Route path="/admin/ingresos" element={<Navigate to="/admin/metricas" replace />} />
        <Route
          path="/admin/dispositivos"
          element={
            <SoloAdministrador>
              <DispositivosAdmin />
            </SoloAdministrador>
          }
        />
        <Route
          path="/admin/auditoria"
          element={
            <SoloAdministrador>
              <AuditoriaAdmin />
            </SoloAdministrador>
          }
        />

        <Route path="/registro/cliente" element={<Navigate to="/" replace />} />
        <Route path="/registro/proveedor" element={<Navigate to="/" replace />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Route>
    </Routes>
  );
}