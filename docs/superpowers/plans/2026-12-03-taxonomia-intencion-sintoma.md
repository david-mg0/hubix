# Taxonomía intención + síntoma — Plan de corrección

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dejar el producto coherente con el eje intención + síntoma/razón: el cliente ya no elige Hardware/Software; el matching, avisos, seed, copy y docs leen `intencion`/`sintoma`/cobertura N:M; `CATEGORIAS_SERVICIO` queda solo derivada.

**Architecture:** No hay migración nueva. Las tablas `perfil_proveedor_intencion`, `perfil_proveedor_razon` y los campos `solicitud.intencion` / `solicitud.sintoma` ya existen (`o2l147n2o2r1`, `p3m258o3p3s2`, `q4n369p4q4t3`). El trabajo es alinear contratos, UI, seed, matching residual y documentos. `categoria_servicio` y `perfil_proveedor_categoria` se conservan como proyección derivada para reportes.

**Tech Stack:** FastAPI + SQLModel (backend), React + Vite (frontend), pytest, Alembic ya aplicado, seed en `backend/app/seed.py` + `seed_catalogo.py`.

## Global Constraints

- Idioma de interfaz y copy: español (México).
- No reescribir migraciones `o2l147n2o2r1`, `p3m258o3p3s2`, `q4n369p4q4t3`.
- `CATEGORIAS_SERVICIO` no es eje de alta ni de matching; solo derivada.
- Matching de avisos y `cubre_*`: par `(intencion, codigo)` vía `cubre_solicitud` en `cobertura_proveedor.py`. Mercado por defecto = todas las abiertas.
- Reclamación ADR-037 (`CategoriaReclamacion`) no es taxonomía de servicio: no renombrarla a intención.
- Contraseña demo: `demo12345`. No inventar cuentas.
- No duplicar el dropdown multi-select de `FiltroMercadoMulti` (trabajo en curso / ya aterrizado).
- No commits a menos que el humano lo pida en la sesión de implementación.
- TDD: test que falla → implementación mínima → test que pasa.

---

## En curso — no duplicar

`frontend/src/components/FiltroMercadoMulti.tsx` ya es un dropdown multi-select (`DropdownMenuCheckboxItem`) con modos `todos | perfil | personalizado` y query `intenciones` / `sintomas` (`__perfil__`). `SolicitudesProveedor` ya lo usa.

Si otro agente sigue tocando ese archivo, **no reimplementar** filtros de mercado. Solo integrar si, al llegar a la Fase 3, el componente cambió de API (`FiltroMercadoEstado`, `parametrosMercadoDesdeFiltros`). Hueco menor aparte, no del dropdown: códigos de razón colisionan (`red` sirve para instalar y para asesoría) porque `CODIGOS_RAZON` deduplica por `valor`. Dejar nota; no pelear con el PR del dropdown.

---

## Qué NO tocar

- Catálogo de reclamación (`CategoriaReclamacion`, UI «Categoría» en abrir reclamación): es ADR-037, otro dominio.
- Migraciones Alembic ya aplicadas; no rehacer el backfill `MAPEO_CATEGORIA_A_PARES`.
- Núcleo ya correcto de cobertura: `CoberturaProveedorCampos`, `AltaUsuarioDialog` (alta admin con tipos de trabajo + razones), `AdminCoberturaProveedor`, `PATCH /proveedor/perfil` con `exigir_lado_administrativo`, `mercado()` que lista todas las abiertas, `tipo_informe_sugerido` / `CampoServicioAcciones`.
- Pagos, ESP32 hardware, paleta/logo, auto-registro, conversión empresa↔negocio.
- `decide()` / aceptar solicitud: no exige cobertura (el mercado es abierto). No añadir ese filtro.

---

## Inventario de huecos

Clave: **B** bloqueante (el usuario ve o usa el eje viejo, o el demo miente) · **I** importante · **M** menor.

### Bloqueantes

| ID | Hallazgo | Archivos / símbolos |
|----|----------|---------------------|
| B1 | El cliente, al publicar, sigue viendo y pudiendo **corregir** «Categoría sugerida» (Hardware/Software/…). El síntoma rellena `categoria` y el POST envía `categoria`. El eje visible no es intención+razón. | `frontend/src/paginas/cliente/SolicitudesCliente.tsx` (`CATEGORIAS_SUGERIDAS`, `setCategoria`, `FieldLabel` «Categoría sugerida», `publicarSolicitud({ categoria })`) |
| B2 | Aviso post-publicación habla de categoría: «no hay proveedores de ${salida.categoria}». | `SolicitudesCliente.tsx` ~L349; copy de `sin_cobertura` |
| B3 | Casos demo sin `intencion`/`sintoma` coherentes. `asegurar_casos_demo` arma 9 expedientes solo con `categoria=_cat("Redes"|"Hardware"|…)`; `intencion` default `arreglar`, `sintoma=None`. `cubre_solicitud` con código vacío → `False`. Mercado los muestra, pero «cubre» y avisos no cuadran. | `backend/app/services/casos.py` `asegurar_casos_demo`; `armar_caso(..., intencion="arreglar", sintoma=None)` |
| B4 | La mayoría de `CASOS_EXTRA` no trae `intencion`; varios ni `sintoma`. Títulos de instalar/asesoría (`Formatear e instalar Windows 11`, `Instalar repetidor`) quedan como `arreglar`. | `backend/app/seed_catalogo.py` `CASOS_EXTRA`; solo dos ítems al final tienen `intencion` (`instalar`/`asesoria`) |
| B5 | Contrato de producto desactualizado: solicitud y perfil proveedor siguen exigiendo **categoría** como campo primario. | `bases/contexto/04-logica-negocio.md` RN-004, RN-005, Campos obligatorios; `03-dominio.md` `CategoriaServicio` / N:M; `otros/atributos.md` `solicitud` sin `intencion`/`sintoma` |

### Importantes

| ID | Hallazgo | Archivos / símbolos |
|----|----------|---------------------|
| I1 | Schema de alta de solicitud aún modela categoría como dato de negocio. Validador `_categoria_requerida`; `_categoria()` resuelve por nombre/id o sugerida. | `backend/app/schemas/solicitudes.py` `SolicitudCrearIn`; `backend/app/services/solicitudes.py` `_categoria` |
| I2 | Flag de mercado se llama `cubre_categoria`. Literal muerto `AmbitoMercado`. GET `/proveedor/categorias` y helper `categoriasProveedor()`. | `MercadoSolicitudOut.cubre_categoria`; `AmbitoMercado`; `backend/app/api/v1/proveedor.py` `listar_categorias_propias`; `frontend/src/api.ts` |
| I3 | Fallback de matching por N:M de categoría si el perfil no tiene filas nuevas. En seed, 4 proveedores sin `COBERTURA_PROVEEDOR` (`sergio.castaneda`, `omar.quiroz`, `ivette.solano`, `gonzalo.parra`) se rellenan con `pares_desde_categorias` (mapeo incompleto: Hardware → solo `arreglar+no_enciende`). | `cobertura_proveedor.proveedor_cubre_solicitud`; `MAPEO_CATEGORIA_A_PARES`; `seed.py` `_asegurar_proveedor`; `seed_catalogo.COBERTURA_PROVEEDOR` vs `PROVEEDORES` |
| I4 | Mercado UI: filtro extra «Categoría (derivada)», columna/detalle «Categoría» primero, placeholder «Buscar título, categoría o colonia». Pins del mapa llevan `categoria` y no intención. | `SolicitudesProveedor.tsx`; `MapaSolicitudes.PinSolicitud` |
| I5 | Listas cliente/admin/inicio agrupan o etiquetan por categoría como eje. | `SolicitudesCliente` columnas `categoria`; `TableroCliente` meta; `Inicio.tsx` «Demanda del mercado» / «por categoría»; `TrabajosAdmin` `meta={c.categoria}`; `DetalleTrabajoAdmin`; `ServicioDetalle` hecho «Categoría»; `DetalleUsuarioAdmin` meta de fila |
| I6 | Admin métricas/tablero: huecos de cobertura por `CategoriaServicio`, no por intención+razón. `tablero.py` no lee `intencion`. | `backend/app/services/tablero.py` «Cobertura de categorías»; `tablero_inicio.py`; `MetricasAdmin.tsx` «Por categoría»; `TableroAdmin.tsx`; `herramientas.ts` «demanda por categoría» |
| I7 | Correo de solicitud nueva: asunto y cuerpo «nueva solicitud de {categoria}». | `adaptadores/avisos.py` `aviso_solicitud_nueva`; `avisos_negocio.avisar_solicitud_nueva(..., categoria=)` |
| I8 | Canal de voz: copy de solicitud «título, descripción, categoría»; informe «mantenimiento, cambio de pieza u otro» (faltan diagnóstico/instalación/asesoría). | `backend/app/services/canal_voz.py` `responder_agente` |
| I9 | `/proveedor/perfil` visible a `tecnico`. GET pasa (`exigir_proveedor`); PATCH exige administrativo → el técnico ve «Guardar» y falla. Spec: el proveedor (lado administrativo / negocio) edita el suyo. | `App.tsx` `SoloLugar` administrativo+tecnico; `PerfilCobertura.tsx`; `herramientas.ts` lugares perfil |
| I10 | Cero tests de `PATCH /proveedor/perfil` (propio vs admin vs técnico). | no hay match en `backend/tests/` |
| I11 | Ficha de cotización: si no hay `cobertura_etiquetas`, cae a `c.categorias.join`. | `DetalleSolicitudCliente.tsx` ~L455; `confianza.ficha_oferente` sigue exponiendo `categorias` |
| I12 | Docs de modelo: `der-cambios.md` y `atributos.md` no listan `perfil_proveedor_intencion` / `_razon` ni `solicitud.intencion`/`sintoma`. `PRODUCT.md` no menciona el eje. Informe en 04 sigue `mantenimiento \| cambio de pieza \| otro`. | `bases/contexto/**`, `PRODUCT.md` |
| I13 | Inicio proveedor: vacío «No hay solicitudes abiertas en el mercado **para tu perfil**» implica mercado filtrado por cobertura. | `Inicio.tsx` `vacio` de `ColaOperativa` |

### Menores

| ID | Hallazgo | Archivos / símbolos |
|----|----------|---------------------|
| M1 | `EmpresaPerfil.tsx`: «asignar servicios y categorías». | empty state equipo |
| M2 | Placeholders de búsqueda «categoría» en cliente y admin. | `SolicitudesCliente`, `TrabajosAdmin` |
| M3 | `CATEGORIAS_SERVICIO` duplicado en `frontend/src/api.ts` (útil solo si queda derivado en reportes). Guías de síntoma aún llevan campo `categoria`. | `api.ts` `SINTOMAS_SOLICITUD`, `RAZONES_*` |
| M4 | Wireframes HTML con filtro «Categoría». | `frontend/wireframes/proveedor-mercado.html`, `flujo-cotizar.html` |
| M5 | Tests de intermediación siguen asertando por nombre de categoría (`{"Redes","Hardware"}`, `cubre_categoria`). Actualizar al renombrar, no como trabajo aislado. | `test_intermediacion_p0_p1.py`, `test_cobertura_proveedor.py` |
| M6 | Filtro mercado: `red` único para instalar y asesoría (ver «En curso»). | `FiltroMercadoMulti.CODIGOS_RAZON` |
| M7 | `clasificacion_pendiente` copy «soporte técnico» / paraguas. Aceptable como derivada si el cliente ya no elige categoría. | `clasificacion.py` `CATEGORIA_PARAGUAS`; ayuda en publicar |

### Ya alineado (no rehacer)

- Alta admin proveedor: `CoberturaProveedorCampos` + `validarAlta` exige intenciones y razones.
- Auto-edición de cobertura: `GET/PATCH /api/v1/proveedor/perfil`; admin `GET/PATCH /api/v1/admin/perfiles-proveedor/{id}`.
- Mercado default todas + query `intenciones`/`sintomas`/`__perfil__`.
- Informe: `TipoHistorial` incluye `diagnostico|instalacion|asesoria`; UI sugiere según intención.
- Matching `cubre_solicitud` por par; avisos solo a `proveedores_para_solicitud`.
- `COBERTURA_PROVEEDOR` explícita para Nortec, Cableado, Taller Espinoza, CiberNorte, RedMar, SoftCosta, PixelFix.

---

## Mapa de archivos

| Archivo | Responsabilidad en este plan |
|---------|------------------------------|
| `frontend/src/paginas/cliente/SolicitudesCliente.tsx` | Quitar selector de categoría; copy sin_cobertura; columna lista |
| `backend/app/schemas/solicitudes.py` | `categoria` opcional derivada; `cubre_categoria` → `cubre` |
| `backend/app/services/solicitudes.py` | Derivar categoría siempre; no exigirla al cliente |
| `backend/app/services/casos.py` | Demo con intención+síntoma |
| `backend/app/seed_catalogo.py` | `CASOS_EXTRA` + cobertura explícita de todos los proveedores |
| `backend/app/services/cobertura_proveedor.py` | Documentar fallback; no usarlo en seed |
| `backend/app/adaptadores/avisos.py` | Copy de correo por intención+razón |
| `backend/app/services/avisos_negocio.py` | Pasar etiquetas, no nombre de categoría |
| `backend/app/services/canal_voz.py` | Copy voz |
| `backend/app/services/tablero.py` / `tablero_inicio.py` | Huecos por intención+razón (categoría como serie secundaria) |
| `frontend/src/paginas/proveedor/SolicitudesProveedor.tsx` | Quitar filtro derivado; eje UI = tipo/razón |
| `frontend/src/paginas/Inicio.tsx` | Gráfica y vacío por intención |
| `frontend/src/paginas/flujo/ServicioDetalle.tsx` | Hecho: tipo de trabajo + razón |
| `frontend/src/paginas/proveedor/PerfilCobertura.tsx` + `App.tsx` | Técnico: lectura; guardar solo administrativo |
| `bases/contexto/04-logica-negocio.md`, `03-dominio.md`, `otros/atributos.md`, `otros/der-cambios.md` | Contrato |
| `PRODUCT.md` | Una frase de eje |
| `backend/tests/test_cobertura_proveedor.py`, `test_intermediacion_p0_p1.py`, nuevo `test_perfil_proveedor.py` | Regresión |

---

### Task 1: Publicar solicitud sin eje de categoría (B1, B2, I1)

**Files:**
- Test: `backend/tests/test_solicitudes.py` (extender) y `backend/tests/test_intermediacion_p0_p1.py`
- Modify: `backend/app/schemas/solicitudes.py` `SolicitudCrearIn`
- Modify: `backend/app/services/solicitudes.py` `_categoria`, `publicar`
- Modify: `frontend/src/paginas/cliente/SolicitudesCliente.tsx` diálogo publicar + aviso `sin_cobertura`
- Modify: `frontend/src/api.ts` `publicarSolicitud` (dejar `categoria` opcional)

**Interfaces:**
- Consumes: `IntencionSolicitud`, `razones_de`, `categoria_sugerida`, `es_clasificacion_pendiente`
- Produces: `SolicitudCrearIn` exige `intencion` + `sintoma` válido; `categoria`/`categoria_id` opcionales. Backend siempre persiste `categoria_id` derivado. Frontend no muestra selector de categoría.

- [ ] **Step 1: Test — publicar sin categoría, con intención+síntoma**

En `backend/tests/test_solicitudes.py` (o el helper `_datos` de flujo), añadir:

```python
def test_publicar_sin_categoria_deriva_por_sintoma() -> None:
    sesion = SesionMemoria()
    cliente = _cliente(sesion)
    _categoria(sesion)  # crea "Redes" u otras vía seed de test; asegurar Hardware
    hardware = CategoriaServicio(nombre="Hardware")
    sesion.add(hardware)
    salida = asyncio.run(
        publicar(
            sesion,
            cliente,
            SolicitudCrearIn(
                titulo="No enciende",
                descripcion="Dell del almacén",
                intencion=IntencionSolicitud.arreglar,
                sintoma=SintomaSolicitud.no_enciende,
                ubicacion=_UBICACION,
            ),
        )
    )
    assert salida.intencion == "arreglar"
    assert salida.sintoma == "no_enciende"
    assert salida.categoria == "Hardware"
```

Asegurar que el fixture de categorías incluya el nombre que `categoria_sugerida("arreglar","no_enciende")` devuelve (`Hardware`). Reutilizar `_categoria` + alta de `Hardware` como en `test_intermediacion_p0_p1.py`.

- [ ] **Step 2: Correr el test y ver que falla**

Run: `cd backend && python -m pytest tests/test_solicitudes.py::test_publicar_sin_categoria_deriva_por_sintoma -v`

Expected: FAIL — validador `SolicitudCrearIn._categoria_requerida` o `_categoria()` 422 «La categoría no existe» / «La categoría es obligatoria».

- [ ] **Step 3: Relajar schema y derivar siempre**

En `SolicitudCrearIn._categoria_requerida` eliminar el `raise ValueError("La categoría es obligatoria")`. Dejar validación de `sintoma` contra `razones_de(self.intencion)`.

En `solicitudes._categoria`:

```python
async def _categoria(session: AsyncSession, datos: SolicitudCrearIn) -> CategoriaServicio:
    pendiente = es_clasificacion_pendiente(datos.sintoma, datos.clasificacion_pendiente, datos.intencion)
    nombre = CATEGORIA_PARAGUAS if pendiente else (categoria_sugerida(datos.intencion, datos.sintoma) or CATEGORIA_PARAGUAS)
    if datos.categoria_id is not None:
        fila = await session.get(CategoriaServicio, datos.categoria_id)
        if fila is not None:
            return fila
    if datos.categoria and datos.categoria.strip():
        fila = await _categoria_por_nombre(session, datos.categoria.strip())
        if fila is not None:
            return fila
    fila = await _categoria_por_nombre(session, nombre)
    if fila is None:
        raise HTTPException(status_code=422, detail="La categoría derivada no existe")
    return fila
```

Compatibilidad: si un cliente viejo manda `categoria`, se acepta pero no es el eje.

- [ ] **Step 4: Quitar el selector en el diálogo de publicar**

En `SolicitudesCliente.tsx` (`PublicarSolicitudDialog`):

- Borrar `CATEGORIAS_SUGERIDAS` y el `Field` «Categoría sugerida».
- Al elegir síntoma, no llamar `setCategoria(item.categoria)`.
- POST: no enviar `categoria` (el backend deriva). Si `api.ts` exige el campo, marcarlo opcional.
- Ayuda del paso 0: «Primero qué necesitas y el síntoma o encargo. Si no estás seguro, elige «No estoy seguro».»
- Aviso `sin_cobertura`:

```tsx
`Se publicó, pero ahora mismo no hay proveedores que atiendan ${etiquetaIntencion(salida.intencion)} · ${etiquetaRazon(salida.intencion, salida.sintoma)}. Nexora ya lo registró; el admin ve la cobertura.`
```

- [ ] **Step 5: Tests backend**

Run: `cd backend && python -m pytest tests/test_solicitudes.py tests/test_intermediacion_p0_p1.py tests/test_cobertura_proveedor.py -q`

Expected: PASS.

- [ ] **Step 6: Criterio de hecho**

Publicar en UI (cuando se implemente) no muestra Hardware/Software. El JSON de alta no requiere `categoria`. `solicitud.categoria` en lecturas sigue existiendo como derivada.

---

### Task 2: Contratos de mercado — `cubre` y basura de categoría (I2, M5)

**Files:**
- Modify: `backend/app/schemas/solicitudes.py` (`cubre_categoria` → `cubre`; borrar `AmbitoMercado`)
- Modify: `backend/app/services/solicitudes.py` kwargs `cubre_categoria=`
- Modify: `frontend/src/api.ts` tipo `Solicitud.cubre_categoria?` → `cubre?` (aceptar ambos un release si hace falta: leer `cubre ?? cubre_categoria`)
- Modify: tests que leen `cubre_categoria`
- Modify: `backend/app/api/v1/proveedor.py` — dejar `GET /proveedor/categorias` marcado como derivado o documentado; no usarlo en UI de mercado
- Modify: `frontend/src/api.ts` `categoriasProveedor` — no llamar desde mercado; se puede dejar para admin o borrar si grep = 0 usos

**Interfaces:**
- Produces: `MercadoSolicitudOut.cubre: bool`

- [ ] **Step 1: Test que el mercado expone `cubre`**

```python
def test_mercado_marca_cubre_por_par() -> None:
    # mismo fixture que test_mercado_muestra_todas_y_marca_cobertura
    todas, _ = asyncio.run(mercado(sesion, empresa))
    cubre = [item for item in todas if item.cubre]
    assert all(hasattr(item, "cubre") for item in todas)
```

Actualizar `test_mercado_muestra_todas_y_marca_cobertura` y `test_mercado_instalar_red_no_mezcla_arreglar` a `.cubre`.

- [ ] **Step 2: Correr y ver FAIL por atributo**

Run: `python -m pytest tests/test_intermediacion_p0_p1.py::test_mercado_marca_cubre_por_par -v`

- [ ] **Step 3: Renombrar campo; alias de compatibilidad una versión**

```python
class MercadoSolicitudOut(SolicitudOut):
    participacion_estado: EstadoParticipacion | None = None
    aceptada_en: datetime | None = None
    costo_mxn: Decimal | None = None
    cubre: bool = True
```

Si Pydantic v2: `Field(validation_alias=AliasChoices("cubre", "cubre_categoria"))` no aplica a output. En frontend:

```ts
cubre?: boolean;
cubre_categoria?: boolean; // legado
```

y al leer: `s.cubre ?? s.cubre_categoria`.

Borrar `AmbitoMercado`.

- [ ] **Step 4: Pytest de intermediación + cobertura**

Run: `python -m pytest tests/test_intermediacion_p0_p1.py tests/test_cobertura_proveedor.py -q`

Expected: PASS.

---

### Task 3: Seed y casos demo coherentes (B3, B4, I3)

**Files:**
- Modify: `backend/app/services/casos.py` `asegurar_casos_demo`
- Modify: `backend/app/seed_catalogo.py` `CASOS_EXTRA`, `COBERTURA_PROVEEDOR`
- Modify: `backend/app/seed.py` — dejar de llamar `pares_desde_categorias` cuando falte spec; fallar o exigir entrada en `COBERTURA_PROVEEDOR`

**Interfaces:**
- Consumes: `armar_caso(..., intencion=, sintoma=, clasificacion_pendiente=, tipo_informe=)`
- Produces: cada solicitud seed con `intencion` y `sintoma` no nulo; cada proveedor con filas en `perfil_proveedor_intencion` y `_razon` explícitas

- [ ] **Step 1: Tabla de mapeo de los 9 casos demo**

Rellenar `sintoma`/`intencion` según el relato (no según la categoría vieja):

| clave | intencion | sintoma | tipo_informe si cerrado |
|-------|-----------|---------|-------------------------|
| La red de recepción se cae cada tarde | arreglar | sin_internet | — |
| Laptop del almacén no enciende | arreglar | no_enciende | — |
| Formatear e instalar Windows 11 en caja 2 | instalar | pos | — (servicio en curso) |
| Limpieza y respaldo del NAS de la oficina | arreglar | no_seguro | mantenimiento |
| Cambio de fuente en la PC de diseño | arreglar | no_enciende | cambio_de_pieza |
| Instalar repetidor Wi-Fi en la bodega de Otay | instalar | red | — |
| La impresora del mostrador… | arreglar | no_seguro | — |
| No se presentó el técnico… (switch) | arreglar | sin_internet | — |
| Revisión de cámaras en el estacionamiento | arreglar | sin_internet | — (hoy está mal como Ciberseguridad) |

«Revisión de cámaras» no es ciberseguridad: `intencion=arreglar` o `diagnosticar`, `sintoma=sin_internet` (o instalar `camaras` si el relato fuera alta nueva; el texto es falla de grabación → arreglar).

- [ ] **Step 2: Test de seed unitario sobre `armar_caso`**

```python
def test_caso_demo_trae_sintoma() -> None:
    # armar un caso mínimo y assert solicitud.sintoma and solicitud.intencion
```

Más práctico: test que recorre las specs de `asegurar_casos_demo` tras un refactor que extraiga la lista a constantes, o un test que falle si `sintoma is None` en `armar_caso` para estado abierta.

Añadir en `armar_caso` (después de crear `Solicitud`):

```python
if not (sintoma or "").strip():
    raise ValueError(f"El caso «{clave}» necesita sintoma")
```

Eso hace fallar el seed actual → luego se rellenan specs.

- [ ] **Step 3: Correr seed en test o pytest del helper**

Run: un test que llame `asegurar_casos_demo` con SesionMemoria.

Expected: FAIL `El caso «La red de recepción…» necesita sintoma`.

- [ ] **Step 4: Rellenar specs demo y CASOS_EXTRA**

Para cada dict de `CASOS_EXTRA` sin `intencion`/`sintoma`, inferir del título/descripcion:

- Instalar Windows / cableado / repetidor → `instalar` + `software`/`red`/`camaras`
- POS se congela / lento → `arreglar` + `lento`
- virus/antivirus → `arreglar` + `virus`
- no_seguro ya está en un caso
- Asesoría compras ya está

Proveedores sin entrada en `COBERTURA_PROVEEDOR` — añadir explícito (según `descripcion` de `PROVEEDORES`), no mapeo por categoría:

```python
"sergio.castaneda@example.com": {  # Bitácora: POS, respaldos, formateo Ensenada
    "intenciones": ["arreglar", "instalar", "asesoria"],
    "razones": [
        ("arreglar", "lento"),
        ("arreglar", "error_pantalla"),
        ("instalar", "pos"),
        ("instalar", "software"),
        ("asesoria", "respaldos"),
    ],
},
"omar.quiroz@example.com": {  # cámaras, repetidores, cableado La Mesa/Otay
    "intenciones": ["instalar", "arreglar"],
    "razones": [
        ("instalar", "camaras"),
        ("instalar", "red"),
        ("arreglar", "sin_internet"),
    ],
},
"ivette.solano@example.com": {  # Tecate: laptops, formateo, redes de casa
    "intenciones": ["arreglar", "instalar"],
    "razones": [
        ("arreglar", "no_enciende"),
        ("arreglar", "lento"),
        ("instalar", "software"),
        ("instalar", "red"),
    ],
},
"gonzalo.parra@example.com": {  # bloqueado; cobertura realista de «visitas mismo día»
    "intenciones": ["arreglar"],
    "razones": [
        ("arreglar", "no_enciende"),
        ("arreglar", "no_seguro"),
        ("arreglar", "lento"),
    ],
},
```

En `_asegurar_proveedor`, si `cobertura is None`: `raise ValueError(f"Falta COBERTURA_PROVEEDOR para {correo}")` en vez de `pares_desde_categorias`. Dejar `pares_desde_categorias` solo para la migración/histórico.

- [ ] **Step 5: `python -m app.seed` (entorno con Postgres) y pytest**

Expected: seed idempotente; casos abiertos con síntoma; `cubre` True para Nortec en «red de recepción» (`arreglar`+`sin_internet` está en su cobertura).

---

### Task 4: UI de mercado, inicio, expediente (I4, I5, I13, M1, M2)

**Files:**
- Modify: `frontend/src/paginas/proveedor/SolicitudesProveedor.tsx`
- Modify: `frontend/src/paginas/proveedor/MapaSolicitudes.tsx` (opcional: pin.titulo ya basta; se puede ignorar `categoria` en el tipo)
- Modify: `frontend/src/paginas/Inicio.tsx`
- Modify: `frontend/src/paginas/cliente/SolicitudesCliente.tsx` lista (columna)
- Modify: `frontend/src/paginas/cliente/TableroCliente.tsx`
- Modify: `frontend/src/paginas/TrabajosAdmin.tsx`, `DetalleTrabajoAdmin.tsx`
- Modify: `frontend/src/paginas/flujo/ServicioDetalle.tsx`
- Modify: `frontend/src/paginas/DetalleUsuarioAdmin.tsx` meta de fila
- Modify: `frontend/src/paginas/proveedor/EmpresaPerfil.tsx` empty copy
- Do **not** modify `FiltroMercadoMulti.tsx` salvo adaptar imports si el otro agente cambió la firma

**Criterio de copy (reutilizar):**

- Columna/filtro primario: «Tipo de trabajo» y «Razón».
- Categoría, si se muestra: etiqueta «Categoría (reportes)» y nunca filtro por defecto.
- Placeholder búsqueda: «Buscar título o colonia».

- [ ] **Step 1: Mercado — quitar `FiltroLista` categoría derivada**

En `SolicitudesProveedor.tsx`:

- Eliminar estado `categoria` / `setCategoria` y el `FiltroLista` `filtro-categoria-solicitudes`.
- Columna conceptual: mostrar `etiquetaIntencion` + `etiquetaRazon` en la tarjeta (ya está en meta); en detalle, `dt` «Tipo de trabajo» / «Razón» en lugar de «Categoría».
- `restablecer` solo limpia búsqueda + `FiltroMercadoMulti`.
- Placeholder: «Buscar título o colonia».
- No filtrar `visibles` por `s.categoria`.

Si `FiltroMercadoMulti` cambió de props, adaptar; no reescribir el dropdown.

- [ ] **Step 2: Inicio proveedor**

Agrupar barras por `etiquetaIntencion(s.intencion)` (no `s.categoria`).

Descripción: «Solicitudes abiertas por tipo de trabajo».

Vacío: «No hay solicitudes abiertas en el mercado.» (quitar «para tu perfil»).

Meta de cola: `[etiquetaIntencion(s.intencion), colonia]`.

- [ ] **Step 3: Listas cliente y admin**

`SolicitudesCliente` columna `ColCaso`: cambiar id `categoria` → `pedido` etiqueta «Pedido», valor `etiquetaIntencion` + `etiquetaRazon` (fallback categoría solo si no hay intención).

`TableroCliente` meta igual.

`TrabajosAdmin` `CeldaPrincipal` meta = pedido, no `c.categoria`. Placeholder sin «categoría».

`ServicioDetalle` hecho:

```tsx
<span>Pedido</span>
<strong>{etiquetaIntencion(detalle.intencion)} · {etiquetaRazon(detalle.intencion, detalle.sintoma)}</strong>
```

`flujo_servicios.py` / `ServicioDetalle` schema: confirmar que `intencion` ya viaja (`flujo_servicios` L172). Si el detalle de servicio no expone `sintoma`, añadirlo en el Out usado por esta ficha.

- [ ] **Step 4: Criterio de hecho**

Ninguna lista operativa del cliente, proveedor o admin usa Hardware/Software como filtro o columna principal. El filtro derivado del mercado desaparece.

---

### Task 5: Avisos, voz, ficha cotización (I7, I8, I11)

**Files:**
- Modify: `backend/app/adaptadores/avisos.py` `aviso_solicitud_nueva`
- Modify: `backend/app/services/avisos_negocio.py` `avisar_solicitud_nueva`
- Modify: `backend/app/services/canal_voz.py`
- Modify: tests que mockean `aviso_solicitud_nueva` kwargs `categoria=`
- Modify: `frontend/src/paginas/cliente/DetalleSolicitudCliente.tsx` ficha «Atiende»

- [ ] **Step 1: Test del copy de correo**

```python
def test_aviso_nueva_usa_intencion_no_categoria(monkeypatch) -> None:
    capturados = {}
    async def fake(**kwargs):
        capturados.update(kwargs)
    monkeypatch.setattr("app.services.avisos_negocio.aviso_solicitud_nueva", fake)
    # publicar con cobertura
    assert "categoria" not in capturados
    assert "intencion" in capturados or "pedido" in capturados
```

Ajustar la firma real elegida. Propuesta:

```python
async def aviso_solicitud_nueva(
    *,
    correo_proveedor: str,
    titulo_solicitud: str,
    pedido: str,
) -> ResultadoExterno:
    asunto = f"Nexora — nueva solicitud: {pedido}"
    texto = (
        f"Hay una solicitud abierta ({pedido}): «{titulo_solicitud}».\n"
        "Entra al mercado de Nexora para aceptarla y cotizar.\n"
    )
```

`pedido` = `f"{etiqueta_intencion(intencion)} · {etiqueta_razon(intencion, sintoma)}"`.

- [ ] **Step 2: FAIL luego implementar**

Run: pytest del test de aviso.

- [ ] **Step 3: Canal de voz**

```python
if dispositivo.perfil_cliente_id is not None:
    return (
        "Puedes publicar una solicitud con título, descripción, qué necesitas "
        "(arreglar, diagnosticar, instalar o asesoría), el síntoma o encargo, y la ubicación. "
        "La web también sirve sin el aparato.",
        "mock_cliente",
    )
if dispositivo.perfil_proveedor_id is not None:
    return (
        "Dicta el informe de servicio: qué se hizo y el tipo "
        "(diagnóstico, mantenimiento, cambio de pieza, instalación, asesoría u otro).",
        "mock_proveedor",
    )
```

Actualizar tests de adaptadores/voz si asertan el string viejo (`test_adaptadores_d8.py` u homólogo).

- [ ] **Step 4: Ficha cotización**

Quitar el fallback a `c.categorias`. Si no hay `cobertura_etiquetas`, no inventar Hardware/Software:

```tsx
{c.cobertura_etiquetas && c.cobertura_etiquetas.length > 0 ? (
  <div><dt>Atiende</dt><dd>{c.cobertura_etiquetas.join(" · ")}</dd></div>
) : null}
```

---

### Task 6: Métricas admin — huecos por cobertura real (I6)

**Files:**
- Modify: `backend/app/services/tablero.py`
- Modify: `backend/app/schemas/tablero.py`
- Modify: `frontend/src/paginas/admin/MetricasAdmin.tsx`, `TableroAdmin.tsx`
- Modify: `frontend/src/herramientas.ts` texto métricas
- Test: `backend/tests/test_admin_d2.py` o el que cubra tablero

**Arquitectura:** La serie «por categoría» puede quedar como **panel secundario** titulado «Categoría (derivada)». El hueco operativo (`sin_cobertura`) se calcula por par intención+código: hay solicitudes abiertas con ese par y cero proveedores activos con ese par en `perfil_proveedor_razon`.

- [ ] **Step 1: Test**

```python
def test_tablero_hueco_por_par_intencion() -> None:
    # proveedor cubre solo instalar+red
    # solicitud abierta arreglar+no_enciende
    # cobertura_pares: el par arreglar/no_enciende tiene sin_cobertura True
    # el par instalar/red tiene proveedores_activos >= 1
```

- [ ] **Step 2: Schema**

```python
class CoberturaParItem(BaseModel):
    intencion: str
    codigo: str
    etiqueta: str
    proveedores_activos: int
    solicitudes_abiertas: int
    sin_cobertura: bool
```

Exponer `cobertura_pares: list[CoberturaParItem]` en el Out de tablero. Conservar `cobertura_categorias` un release, etiquetado derivado.

- [ ] **Step 3: Implementar conteo en `tablero.py`**

Leer `PerfilProveedorIntencion` / `PerfilProveedorRazon` y `Solicitud.intencion`/`sintoma`. No usar solo `perfil_proveedor_categoria` para `sin_cobertura`.

- [ ] **Step 4: UI MetricasAdmin / TableroAdmin**

Panel principal «Por tipo de trabajo / razón». El panel «Por categoría» se subtitula «derivada, no define matching».

`herramientas.ts`: «Comisión, demanda por tipo de trabajo y lo que publican…».

---

### Task 7: Permisos de perfil (I9, I10)

**Files:**
- Test: `backend/tests/test_perfil_proveedor.py` (nuevo)
- Modify: `frontend/src/App.tsx` y/o `PerfilCobertura.tsx`
- Modify: `frontend/src/herramientas.ts` `lugares` de Perfil

**Regla:** GET perfil propio: cualquier usuario del perfil (técnico puede **ver**). PATCH: `exigir_lado_administrativo` (ya). Admin: crea/edita **otros** por `/admin/perfiles-proveedor/{id}`. El técnico no ve el botón Guardar.

- [ ] **Step 1: Tests API**

```python
def test_tecnico_no_edita_perfil() -> None:
    # PATCH /proveedor/perfil con usuario funcion tecnico → 403

def test_administrativo_edita_perfil_propio() -> None:
    # PATCH 200 y persiste razones

def test_admin_edita_otro_perfil() -> None:
    # PATCH /admin/perfiles-proveedor/{id} 200
```

Usar `SesionMemoria` + servicios `editar_perfil_proveedor` / `exigir_lado_administrativo`, no hace falta HTTP si el resto del repo testa servicios. Si hay TestClient, preferirlo.

- [ ] **Step 2: FAIL en técnico PATCH** — el servicio ya 403; el test debe existir. El hueco real es UI.

- [ ] **Step 3: UI**

`PerfilCobertura`: `const puedeEditar = usuario.funcion === "administrativo" || usuario.funcion === "administrativo_campo"`.

- Técnico: campos `readOnly`/`disabled`, sin botón Guardar, texto «Solo el administrativo del perfil puede cambiar la cobertura.»
- Opcional: `App.tsx` `SoloLugar={["administrativo"]}` y quitar tecnico de `herramientas.ts` lugares — más simple si el técnico no necesita ver cobertura. Preferencia: **lectura** para técnico (sabe qué atiende la empresa) + sin guardar.

---

### Task 8: Documentación de producto (B5, I12)

**Files:**
- Modify: `bases/contexto/04-logica-negocio.md`
- Modify: `bases/contexto/03-dominio.md`
- Modify: `bases/contexto/otros/atributos.md`
- Modify: `bases/contexto/otros/der-cambios.md`
- Modify: `PRODUCT.md` (Capabilities, una viñeta)
- No hace falta ADR nuevo si el humano no lo pidió; sí actualizar campos obligatorios. Si el equipo exige ADR, añadir en `06-decisiones.md` un ADR-0xx corto «Eje de matching: intención + síntoma».

- [ ] **Step 1: RN-004**

Sustituir:

- Entonces: la solicitud queda abierta con el problema, **la intención, el síntoma o razón**, y la ubicación.
- Lo que se cierra al aceptar: título, descripción, **intención, síntoma**, ubicación. La categoría derivada no se edita a mano.

Campos obligatorios **Perfil proveedor:** … al menos **un tipo de trabajo (`intencion`) y un síntoma/razón** cubiertos. Las categorías Hardware/Software/… se derivan.

**Solicitud:** título, descripción, `intencion` (`arreglar|diagnosticar|instalar|asesoria`), `sintoma` (código del catálogo de esa intención), ubicación.

**Informe:** tipo `diagnostico | mantenimiento | cambio_de_pieza | instalacion | asesoria | otro_servicio`.

- [ ] **Step 2: Dominio**

`PerfilProveedor` N:M `Intencion` y N:M `(intencion, razon)`. N:M `CategoriaServicio` **derivada**.

Entidades nuevas en der-cambios: `PerfilProveedorIntencion`, `PerfilProveedorRazon`. Solicitud: columnas `intencion`, `sintoma`, `clasificacion_pendiente`.

- [ ] **Step 3: atributos.md**

Documentar tablas y columnas con los mismos nombres que `entities.py`.

- [ ] **Step 4: PRODUCT.md**

En Capabilities: el solicitante elige qué necesita (arreglar / diagnosticar / instalar / asesoría) y el síntoma o razón; no elige Hardware/Software.

---

### Task 9: Limpieza menor y tests de contrato (M3–M7)

**Files:** tests + copy residual

- [ ] **Step 1:** Grep de control (no debe quedar Hardware/Software como etiqueta de filtro o de alta):

```
rg -n "Categoría sugerida|CATEGORIAS_SUGERIDAS|cubre_categoria|AmbitoMercado|proveedores de \$\{" frontend backend
```

Expected: cero en UI de cliente/alta/mercado. Permitido: `clasificacion.py` mapas derivados, migración, `CATEGORIAS_SERVICIO`, reclamación ADR-037, comentarios de mapeo.

- [ ] **Step 2:** `python -m pytest backend/tests -q`

Expected: PASS.

- [ ] **Step 3:** Wireframes (M4): una línea en `proveedor-mercado.html` «Tipo de trabajo / Razón» en vez de «Categoría». No rediseñar.

---

## Orden de implementación

1. Task 1 (cliente deja de elegir categoría) — desbloquea el producto.
2. Task 3 (seed) — el demo deja de mentir; se puede hacer en paralelo a 1 si no chocan archivos (`casos.py` vs frontend).
3. Task 2 (rename `cubre`) — junto con tests de 1.
4. Task 4 (listas/UI) — no tocar `FiltroMercadoMulti`.
5. Task 5 (correos/voz/ficha).
6. Task 6 (métricas).
7. Task 7 (permisos UI).
8. Task 8 (docs).
9. Task 9 (grep + pytest full).

## Criterio de hecho global

- Publicar: solo intención + síntoma/razón. Cero selector Hardware/Software.
- Matching/avisos: par `(intencion, codigo)`. Mercado default = todas las abiertas. Filtros = los de `FiltroMercadoMulti` (no rehacer).
- Seed: toda solicitud con síntoma; todo proveedor con cobertura explícita.
- Admin métricas: hueco por par, categoría como derivada.
- Técnico no guarda el perfil; admin edita otros; administrativo/negocio edita el suyo.
- `bases/contexto` y `PRODUCT.md` describen el eje nuevo.
- Reclamación sigue siendo su catálogo.

## Verificación (sesión de implementación, no esta)

```powershell
cd backend
.\.venv\Scripts\Activate.ps1
python -m pytest -q
python -m app.seed
```

Frontend: `pnpm dev`. Cuentas: `cliente@example.com`, `proveedor@example.com`, `tecnico@example.com`, `admin@example.com` / `demo12345`. Esta sesión de plan **no** abre el navegador.
