# Dominio

El DER (`bases/NEXORA_DR_ER-DER.jpg`) es la base. No está congelado: se agregan, modifican o eliminan entidades cuando el desarrollo lo pide (ADR-008). El listado de lo que ya cambió está en [`otros/der-cambios.md`](otros/der-cambios.md). Los atributos de cada tabla están en [`otros/atributos.md`](otros/atributos.md).

## Glosario

| Término | Significado en Nexora |
|---------|------------------------|
| Usuario solicitante | Usuario del perfil cliente. Publica solicitudes. |
| Perfil cliente | Lado solicitante. Persona o empresa. Tiene un solo usuario. |
| `tipo_cuenta` | `cliente`, `empresa`, `negocio` o `administrador`. El valor `proveedor` queda fuera de uso. No confundir `empresa` aquí con `PerfilCliente.tipo = empresa`. |
| Perfil proveedor | Lo tienen las cuentas `empresa` y `negocio`. |
| Empresa (`tipo_cuenta`) | Proveedor multi-usuario (administrativos y técnicos). |
| Negocio (`tipo_cuenta`) | Proveedor de una sola cuenta, función `administrativo_campo`. |
| Usuario de proveedor | En `empresa`: función `administrativo` o `tecnico`. En `negocio`: `administrativo_campo`. |
| Administrativo de campo | Única cuenta de un `negocio`. Oficina, campo y reclamación. |
| Técnico | En `empresa`, usuario con función `tecnico` que realiza el servicio. En `negocio`, el `administrativo_campo` es el técnico del servicio. |
| Administrador de plataforma | Supervisa el sistema. No pertenece a un perfil cliente ni proveedor. |
| Solicitud | Petición publicada por un perfil cliente. Puede recibir varias cotizaciones. |
| Cotización | Propuesta de un proveedor con costo y condiciones. |
| Servicio | Trabajo que empieza cuando el cliente acepta una cotización. |
| Historial | Lista de servicios dados (cada uno con su informe). Para consulta y recontratación. |
| Informe de servicio | Documento de campo de un servicio: qué se hizo. Obligatorio para cerrar. No es el reporte. |
| Reporte | Mediciones relevantes de las acciones de un perfil cliente o proveedor. No es el historial ni el informe. |
| Sanción | Aviso registrado contra un perfil cliente o proveedor. A la tercera marca, bloquea a todos los usuarios de ese perfil. |
| Reclamación | Trámite sobre un servicio. La abre el cliente o un administrativo del proveedor. El administrador la cierra con o sin marca. Al procesar baja de perfil, las `abierta` de ese perfil pasan a `cerrada` sin marca. |
| Soporte técnico | Identificar, solucionar, mantener o reparar equipos, dispositivos o software. |
| Intención (tipo de trabajo) | Lo que el cliente pide: `arreglar`, `diagnosticar`, `instalar` o `asesoria`. Eje de matching con el proveedor. |
| Síntoma o razón | Código del catálogo ligado a la intención (p. ej. `sin_internet`, `no_enciende`, `red`, `compras`). El cliente lo elige al publicar; el proveedor declara qué pares atiende. |
| Categoría de servicio | Proyección derivada (`Hardware`, `Software`, `Redes`, …) a partir de intención+síntoma. Sirve para reportes; no es el eje de alta ni de matching. |

## Entidades

### Usuario
- Cuenta de acceso. Pertenece a un perfil cliente o a un perfil proveedor, no a los dos.
- El administrador de plataforma es usuario sin esos perfiles.
- Obtiene muchos `TokenRecuperacion`.

### PerfilCliente
- Un usuario.
- Crea solicitudes (1:N).
- Tiene ubicación y equipos de cómputo (1:N).

### PerfilProveedor
- Si `tipo_cuenta = empresa`: muchos usuarios (administrativos y técnicos). Si `tipo_cuenta = negocio`: un solo usuario (`administrativo_campo`) (ADR-044).
- N:M con tipos de trabajo (`perfil_proveedor_intencion`) y con pares `(intencion, razon)` en `perfil_proveedor_razon`. Eso define matching y avisos.
- N:M con `CategoriaServicio` (`perfil_proveedor_categoria`) como **proyección derivada** al guardar cobertura (reportes).
- N:M `Notifica` con `Solicitud`. Cada participación tiene un estado: `pendiente`, `rechazada`, `aceptada`, `vencida`, `retirada` o `cotizada` (ADR-016).

### EquipoComputo
- Equipo del perfil cliente.

### Ubicacion
- Cada perfil cliente, perfil proveedor y solicitud tiene la suya. No es una fila compartida entre los tres.

### CategoriaServicio
- Catálogo de nombres (`Hardware`, `Software`, `Redes`, …). Se **deriva** de intención+síntoma en solicitudes y de la cobertura del proveedor; no se elige como eje principal en el alta del cliente.

### Solicitud
- La crea el perfil cliente con `intencion`, `sintoma` (o razón) y ubicación. `categoria_id` se persiste como categoría derivada para reportes.
- 1:N cotizaciones. Varios proveedores pueden cotizar; el cliente elige una (ADR-006).

### Cotizacion
- De un perfil proveedor hacia una solicitud.
- Si el cliente la acepta, da origen a un servicio.

### Servicio
- Lo realiza un usuario técnico del perfil proveedor.
- Al cerrarse deja un informe de servicio y entra al historial.

### InformeServicio
- Documento de campo de un servicio (qué se hizo). Distinto de `Reporte` y del historial como lista (ADR-038).
- Antes se llamaba `HistorialServicio`.

### Reporte
- Medición de una acción de un perfil cliente o proveedor.
- Hay que agregarlo al DER. No estaba dibujado.

### Calificacion
- Una por lado y por servicio (cliente → proveedor y proveedor → cliente).
- Valor de 1 a 5. Si ese lado no calificó a mano al cerrar el servicio, el valor es 4.5 y queda fijo.
- Comentario opcional.
- Hay que agregarla al DER.

### Sancion
- Asociada a un perfil cliente o a un perfil proveedor.
- Lleva conteo. A la tercera marca bloquea a todos los usuarios de ese perfil (bloqueo, no baja). El mismo código puede repetirse y cada registro suma (ADR-048).
- Causa del catálogo fijo más descripción. El notificado ve «equipo Nexora», no el admin concreto (ADR-036).
- Hay que agregarla al DER. La advertencia se notifica y suma al mismo conteo que la sanción (ADR-022).

### Reclamacion
- Ligada a un servicio. La abre el usuario del perfil cliente o un administrativo del proveedor de ese servicio.
- Estados: `abierta` o `cerrada`. Cancelar el servicio y reclamar son actos distintos (ADR-035). Al procesar baja de perfil, las `abierta` de servicios de ese perfil pasan a `cerrada` sin marca (ADR-047).
- Al abrir: categoría del catálogo fijo y texto de motivo (ADR-037). Ese catálogo no es el de causas de marca (RN-011 Advertencias y sanciones).
- Hay que agregarla al DER.

### DispositivoEsp32
- Equipo de campo. El administrador lo asigna a un perfil cliente o a un perfil proveedor (alquiler, RN-018 Alquiler de ESP32). Al procesar baja de perfil se desasigna y vuelve al pool (ADR-046).
- Canal de voz ida y vuelta hacia el agente de IA (RN-019 Canal de voz).
- Hay que agregarlo al DER.

### Tarifa
- Tramos de comisión al cerrar un servicio (RN-016 Ingresos simulados) y N % del alquiler de ESP32 (RN-018). El admin los edita. Hay que agregarla al DER.

## Relaciones vigentes

```text
Usuario 1──1 PerfilCliente
Usuario N──1 PerfilProveedor   (empresa: muchos; negocio: 1──1)
Usuario 1──N TokenRecuperacion
PerfilCliente 1──N EquipoComputo
PerfilCliente 1──N Solicitud
PerfilProveedor N──M IntencionTrabajo   (perfil_proveedor_intencion)
PerfilProveedor N──M RazonCobertura     (perfil_proveedor_razon: intencion + codigo)
PerfilProveedor N──M CategoriaServicio  (derivada; perfil_proveedor_categoria)
PerfilProveedor N──M Solicitud   (notificación / participación)
Solicitud 1──N Cotizacion
Cotizacion 1──0..1 Servicio
Servicio N──1 Usuario            (técnico que lo realiza)
Servicio 1──1 InformeServicio
Perfil 1──N Reporte
Servicio 1──2 Calificacion       (una de cada lado)
Servicio 1──N Reclamacion
Perfil 1──N Sancion
Perfil 0..1──N DispositivoEsp32   (alquiler; cliente o proveedor)
```

La entidad `Tecnico` del dibujo original queda reemplazada por el usuario del perfil proveedor con función técnico (ADR-007).

## Invariantes

- Una solicitud la crea un perfil cliente.
- Un usuario no tiene los dos perfiles. Un `negocio` no tiene un segundo usuario.
- Varios proveedores pueden cotizar la misma solicitud abierta. Aceptar no la reserva. Solo se asigna al elegir una cotización enviada.
- Tras aceptar hay 24 horas para cotizar. Al vencer, o si el cliente retira esa participación, la solicitud sigue abierta.
- Denegar oculta la solicitud para ese proveedor y avisa al cliente. No cierra la solicitud.
- El historial lista servicios dados. El informe de servicio documenta lo realizado en uno. El reporte mide acciones del perfil. No se sustituyen.
- El técnico asignado a un servicio activo y los administrativos de ese perfil ven el historial y el detalle del cliente. Los demás técnicos de la misma empresa no. Sin servicio activo, ese acceso no existe.
- La advertencia y la sanción notifican y no bloquean hasta la tercera marca, que bloquea a todos los usuarios del perfil (bloqueo, no baja). El mismo código puede repetirse y cada registro suma (ADR-048).
- Cancelar un servicio y abrir una reclamación son actos distintos. La reclamación va ligada a un servicio.
- Los archivos viven en Cloudinary; la base guarda la referencia.
