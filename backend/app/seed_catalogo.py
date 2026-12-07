"""Catálogo de la seed local. Solo datos; `seed.py` los aplica."""

from __future__ import annotations

from typing import Any

from app.models.enums import (
    CategoriaReclamacion,
    CodigoMarca,
    EstadoParticipacion,
    EstadoServicio,
    EstadoSolicitud,
    FuncionProveedor,
    ModalidadServicio,
    TipoEquipoComputo,
    TipoHistorial,
    TipoMarca,
    TipoPerfilCliente,
    TipoPerfilProveedor,
)
from app.schemas.auth import UbicacionIn

ADMIN_CORREO = "admin@example.com"
CLIENTE_CORREO = "cliente@example.com"
PROVEEDOR_CORREO = "proveedor@example.com"
PROVEEDOR2_CORREO = "proveedor2@example.com"
TECNICO_CORREO = "tecnico@example.com"
NEGOCIO_CORREO = "negocio@example.com"

# Cobertura explícita por correo del administrativo principal (idempotente en re-sembrado).
COBERTURA_PROVEEDOR: dict[str, dict[str, Any]] = {
    PROVEEDOR_CORREO: {
        "intenciones": ["arreglar", "diagnosticar", "instalar"],
        "razones": [
            ("arreglar", "no_enciende"),
            ("arreglar", "sin_internet"),
            ("arreglar", "no_seguro"),
            ("diagnosticar", "sin_internet"),
            ("instalar", "red"),
        ],
    },
    PROVEEDOR2_CORREO: {
        "intenciones": ["instalar", "arreglar"],
        "razones": [("instalar", "red"), ("instalar", "camaras"), ("arreglar", "sin_internet")],
    },
    NEGOCIO_CORREO: {
        "intenciones": ["arreglar"],
        "razones": [("arreglar", "no_enciende"), ("arreglar", "lento"), ("arreglar", "no_seguro")],
    },
    "alma.robles@example.com": {
        "intenciones": ["arreglar", "asesoria"],
        "razones": [("arreglar", "virus"), ("asesoria", "seguridad"), ("arreglar", "lento")],
    },
    "teresa.aguilar@example.com": {
        "intenciones": ["instalar", "arreglar"],
        "razones": [("instalar", "red"), ("instalar", "camaras"), ("arreglar", "sin_internet")],
    },
    "diego.llamas@example.com": {
        "intenciones": ["instalar", "arreglar"],
        "razones": [
            ("instalar", "software"),
            ("instalar", "pos"),
            ("arreglar", "lento"),
            ("arreglar", "error_pantalla"),
        ],
    },
    "raul.pineda@example.com": {
        "intenciones": ["arreglar"],
        "razones": [("arreglar", "no_enciende"), ("arreglar", "no_seguro")],
    },
    "sergio.castaneda@example.com": {
        "intenciones": ["arreglar", "instalar", "asesoria"],
        "razones": [
            ("arreglar", "lento"),
            ("arreglar", "error_pantalla"),
            ("instalar", "pos"),
            ("instalar", "software"),
            ("asesoria", "respaldos"),
        ],
    },
    "omar.quiroz@example.com": {
        "intenciones": ["instalar", "arreglar"],
        "razones": [
            ("instalar", "camaras"),
            ("instalar", "red"),
            ("arreglar", "sin_internet"),
        ],
    },
    "ivette.solano@example.com": {
        "intenciones": ["arreglar", "instalar"],
        "razones": [
            ("arreglar", "no_enciende"),
            ("arreglar", "lento"),
            ("instalar", "software"),
            ("instalar", "red"),
        ],
    },
    "gonzalo.parra@example.com": {
        "intenciones": ["arreglar"],
        "razones": [
            ("arreglar", "no_enciende"),
            ("arreglar", "no_seguro"),
            ("arreglar", "lento"),
        ],
    },
}


def taxonomia_caso_extra(spec: dict[str, Any]) -> tuple[str, str]:
    """Completa intención y síntoma en CASOS_EXTRA cuando faltan (inferencia por título/descripción)."""
    intencion = spec.get("intencion")
    sintoma = spec.get("sintoma")
    clave = str(spec.get("clave", "")).lower()
    desc = str(spec.get("descripcion", "")).lower()
    texto = f"{clave} {desc}"

    razones_instalar = {"pos", "software", "red", "camaras"}
    razones_asesoria = {"compras", "respaldos", "seguridad"}

    if sintoma and not intencion:
        if sintoma in razones_asesoria:
            intencion = "asesoria"
        elif sintoma in razones_instalar:
            intencion = "instalar"
        else:
            intencion = "arreglar"

    if not sintoma:
        if any(p in texto for p in ("instalar", "formate", "windows", "cableado", "repetidor", "cámara", "camara")):
            intencion = intencion or "instalar"
            if "pos" in texto or "punto de venta" in texto or "softrestaurant" in texto:
                sintoma = "pos"
            elif "cámara" in texto or "camara" in texto or "nvr" in texto:
                sintoma = "camaras"
            elif "wifi" in texto or "repetidor" in texto or "wi-fi" in texto:
                sintoma = "red"
            else:
                sintoma = "software"
        elif "asesor" in texto or "compra" in texto:
            intencion = intencion or "asesoria"
            sintoma = "compras"
        elif "virus" in texto or "antivirus" in texto or "malware" in texto or "ransomware" in texto:
            intencion = intencion or "arreglar"
            sintoma = "virus"
        elif "lento" in texto or "congela" in texto:
            intencion = intencion or "arreglar"
            sintoma = "lento"
        elif any(p in texto for p in ("no enciende", "apaga", "fuente", "disco", "ssd")):
            intencion = intencion or "arreglar"
            sintoma = "no_enciende"
        elif any(p in texto for p in ("internet", " switch", "wifi", "red ", "módem", "modem")):
            intencion = intencion or "arreglar"
            sintoma = "sin_internet"
        else:
            intencion = intencion or "arreglar"
            sintoma = "no_seguro"

    return str(intencion or "arreglar"), str(sintoma or "no_seguro")

LUGARES: dict[str, dict[str, Any]] = {
    "centro": {
        "coords": (32.514900, -117.038200),
        "ubi": UbicacionIn(
            calle_numero="Av. Revolución 1480",
            colonia="Zona Centro",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22000",
        ),
    },
    "rio": {
        "coords": (32.530100, -117.019800),
        "ubi": UbicacionIn(
            calle_numero="Paseo de los Héroes 9350 int. 4",
            colonia="Zona Río",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22010",
        ),
    },
    "playas": {
        "coords": (32.530500, -117.117300),
        "ubi": UbicacionIn(
            calle_numero="Paseo Pedregal 220-B",
            colonia="Playas de Tijuana",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22504",
        ),
    },
    "otay": {
        "coords": (32.547600, -116.938000),
        "ubi": UbicacionIn(
            calle_numero="Blvd. Lázaro Cárdenas 1850",
            colonia="Otay Constituyentes",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22457",
        ),
    },
    "mesa": {
        "coords": (32.502400, -116.978200),
        "ubi": UbicacionIn(
            calle_numero="Blvd. Díaz Ordaz 15400 local 12",
            colonia="La Mesa",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22650",
        ),
    },
    "hipodromo": {
        "coords": (32.509800, -117.009400),
        "ubi": UbicacionIn(
            calle_numero="Blvd. Agua Caliente 10450",
            colonia="Hipódromo",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22020",
        ),
    },
    "libertad": {
        "coords": (32.533400, -117.052800),
        "ubi": UbicacionIn(
            calle_numero="Av. de la Amistad 812",
            colonia="Libertad",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22400",
        ),
    },
    "cacho": {
        "coords": (32.518600, -117.026900),
        "ubi": UbicacionIn(
            calle_numero="Av. Cacho 320",
            colonia="Cacho",
            ciudad="Tijuana",
            estado="Baja California",
            codigo_postal="22150",
        ),
    },
    "mexicali": {
        "coords": (32.624500, -115.452300),
        "ubi": UbicacionIn(
            calle_numero="Av. Francisco L. Montejano 1080",
            colonia="Centro Cívico",
            ciudad="Mexicali",
            estado="Baja California",
            codigo_postal="21000",
        ),
    },
    "mexicali_industrial": {
        "coords": (32.640200, -115.467800),
        "ubi": UbicacionIn(
            calle_numero="Blvd. Héctor Terán Terán 2100",
            colonia="Industrial",
            ciudad="Mexicali",
            estado="Baja California",
            codigo_postal="21090",
        ),
    },
    "ensenada": {
        "coords": (31.866700, -116.596400),
        "ubi": UbicacionIn(
            calle_numero="Av. Ruiz 345",
            colonia="Centro",
            ciudad="Ensenada",
            estado="Baja California",
            codigo_postal="22800",
        ),
    },
    "ensenada_playitas": {
        "coords": (31.855400, -116.607900),
        "ubi": UbicacionIn(
            calle_numero="Blvd. Costero 1780",
            colonia="Playitas",
            ciudad="Ensenada",
            estado="Baja California",
            codigo_postal="22800",
        ),
    },
    "rosarito": {
        "coords": (32.366000, -117.061800),
        "ubi": UbicacionIn(
            calle_numero="Blvd. Benito Juárez 2108",
            colonia="Centro",
            ciudad="Playas de Rosarito",
            estado="Baja California",
            codigo_postal="22710",
        ),
    },
    "tecate": {
        "coords": (32.566900, -116.627800),
        "ubi": UbicacionIn(
            calle_numero="Av. Juárez 180",
            colonia="Centro",
            ciudad="Tecate",
            estado="Baja California",
            codigo_postal="21400",
        ),
    },
}

ADMINS: list[dict[str, str]] = [
    {
        "nombre": "Héctor Rivas",
        "correo": ADMIN_CORREO,
        "telefono": "6641201847",
    },
    {
        "nombre": "Marisol Peña",
        "correo": "admin.marisol@example.com",
        "telefono": "6641201848",
    },
]

CLIENTES: list[dict[str, Any]] = [
    {
        "nombre": "Daniela Camacho",
        "correo": CLIENTE_CORREO,
        "telefono": "6641854321",
        "tipo": TipoPerfilCliente.persona,
        "lugar": "playas",
        "nota": "Café de Playas; iPad de menú, cajas y NAS chico.",
    },
    {
        "nombre": "Rodrigo Salinas",
        "correo": "rodrigo.salinas@example.com",
        "telefono": "6642781904",
        "tipo": TipoPerfilCliente.persona,
        "lugar": "otay",
        "nota": "Restaurante en Otay; SoftRestaurant y almacén.",
    },
    {
        "nombre": "Patricia Núñez",
        "correo": "patricia.nunez@example.com",
        "telefono": "6865512098",
        "tipo": TipoPerfilCliente.empresa,
        "nombre_comercial": "Distribuidora del Pacífico",
        "lugar": "mexicali",
        "nota": "Cajas, almacén SAE y cámaras en sucursales.",
    },
    {
        "nombre": "Javier Morales",
        "correo": "javier.morales@example.com",
        "telefono": "6644012288",
        "tipo": TipoPerfilCliente.persona,
        "lugar": "rio",
        "nota": "Despacho contable en Zona Río.",
    },
    {
        "nombre": "Lucía Herrera",
        "correo": "lucia.herrera@example.com",
        "telefono": "6648903344",
        "tipo": TipoPerfilCliente.empresa,
        "nombre_comercial": "Clínica Santa Fe",
        "lugar": "hipodromo",
        "nota": "Expediente clínico y red de consultorios.",
    },
    {
        "nombre": "Andrés Vega",
        "correo": "andres.vega@example.com",
        "telefono": "6651120098",
        "tipo": TipoPerfilCliente.persona,
        "lugar": "tecate",
        "nota": "Freelance; pidió baja de perfil y sigue en trámite.",
    },
    {
        "nombre": "Fabiola Méndez",
        "correo": "fabiola.mendez@example.com",
        "telefono": "6461782201",
        "tipo": TipoPerfilCliente.empresa,
        "nombre_comercial": "Hotel Mar de Cortez",
        "lugar": "ensenada_playitas",
        "nota": "Lobby, cámaras y Wi-Fi de huéspedes.",
    },
    {
        "nombre": "Héctor Padilla",
        "correo": "hector.padilla@example.com",
        "telefono": "6862201190",
        "tipo": TipoPerfilCliente.empresa,
        "nombre_comercial": "Taller Automotriz Padilla",
        "lugar": "mexicali_industrial",
        "nota": "Mostrador de refacciones y patio de servicio.",
    },
    {
        "nombre": "Sofía Rangel",
        "correo": "sofia.rangel@example.com",
        "telefono": "6461557788",
        "tipo": TipoPerfilCliente.empresa,
        "nombre_comercial": "Farmacia del Puerto",
        "lugar": "ensenada",
        "nota": "Caja, inventario y recetas electrónicas.",
    },
    {
        "nombre": "Miguel Ángel Soto",
        "correo": "miguel.soto@example.com",
        "telefono": "6641990021",
        "tipo": TipoPerfilCliente.persona,
        "lugar": "playas",
        "nota": "Casa-oficina; vuelve a contratar a Nora.",
    },
    {
        "nombre": "Carmen Ibarra",
        "correo": "carmen.ibarra@example.com",
        "telefono": "6643339012",
        "tipo": TipoPerfilCliente.empresa,
        "nombre_comercial": "Escuela Técnica Valle",
        "lugar": "mesa",
        "nota": "Aula de cómputo y laboratorio de redes.",
    },
    {
        "nombre": "Bruno Castaños",
        "correo": "bruno.castanos@example.com",
        "telefono": "6642771450",
        "tipo": TipoPerfilCliente.persona,
        "lugar": "libertad",
        "nota": "Abarrotes de barrio; un solo punto de venta.",
    },
    {
        "nombre": "Irene Paredes",
        "correo": "irene.paredes@example.com",
        "telefono": "6645017766",
        "tipo": TipoPerfilCliente.persona,
        "lugar": "cacho",
        "nota": "Dos advertencias por reclamación indebida.",
    },
    {
        "nombre": "Paola Durán",
        "correo": "paola.duran@example.com",
        "telefono": "6646128830",
        "tipo": TipoPerfilCliente.empresa,
        "nombre_comercial": "Bodega Fría del Este",
        "lugar": "otay",
        "nota": "Cámaras de cuarto frío y NAS de bitácoras.",
    },
]

PROVEEDORES: list[dict[str, Any]] = [
    {
        "nombre": "Luis Armendáriz",
        "correo": PROVEEDOR_CORREO,
        "telefono": "6642220188",
        "tipo": TipoPerfilProveedor.empresa,
        "tipo_cuenta": "empresa",
        "nombre_comercial": "Nortec Sistemas",
        "lugar": "centro",
        "categorias": ["Soporte técnico", "Redes", "Hardware"],
        "descripcion": (
            "Soporte a PyMEs en Tijuana: redes de oficina, PCs de escritorio y servidores "
            "chicos. Atención en sitio de lunes a sábado."
        ),
    },
    {
        "nombre": "Marta Villalobos",
        "correo": PROVEEDOR2_CORREO,
        "telefono": "6642337741",
        "tipo": TipoPerfilProveedor.empresa,
        "tipo_cuenta": "empresa",
        "nombre_comercial": "Cableado del Valle",
        "lugar": "rio",
        "categorias": ["Redes", "Ciberseguridad"],
        "descripcion": (
            "Cableado estructurado, rack y Wi-Fi para oficinas y locales en zona este de Tijuana. "
            "Trabajos de 8 a 32 puntos."
        ),
    },
    {
        "nombre": "Sergio Castañeda",
        "correo": "sergio.castaneda@example.com",
        "telefono": "6461783340",
        "tipo": TipoPerfilProveedor.empresa,
        "tipo_cuenta": "empresa",
        "nombre_comercial": "Bitácora Informática",
        "lugar": "ensenada",
        "categorias": ["Software", "Soporte técnico", "Hardware"],
        "descripcion": (
            "Mantenimiento de software de punto de venta, respaldos y formateo de equipos "
            "en Ensenada y San Quintín."
        ),
    },
    {
        "nombre": "Nora Espinoza",
        "correo": NEGOCIO_CORREO,
        "telefono": "6611042289",
        "tipo": TipoPerfilProveedor.persona,
        "tipo_cuenta": "negocio",
        "nombre_comercial": "Taller Espinoza",
        "lugar": "rosarito",
        "categorias": ["Hardware", "Soporte técnico"],
        "descripcion": (
            "Reparación de laptops y desktops a domicilio en Rosarito y sur de Tijuana. "
            "Una sola persona; cita por la mañana o por la tarde."
        ),
    },
    {
        "nombre": "Omar Quiroz",
        "correo": "omar.quiroz@example.com",
        "telefono": "6648901123",
        "tipo": TipoPerfilProveedor.persona,
        "tipo_cuenta": "negocio",
        "nombre_comercial": "Omar Quiroz — Técnico",
        "lugar": "mesa",
        "categorias": ["Redes", "Hardware"],
        "descripcion": (
            "Instalación de cámaras, repetidores Wi-Fi y cableado en casas y locales chicos "
            "de La Mesa y Otay."
        ),
    },
    {
        "nombre": "Alma Robles",
        "correo": "alma.robles@example.com",
        "telefono": "6864410092",
        "tipo": TipoPerfilProveedor.empresa,
        "tipo_cuenta": "empresa",
        "nombre_comercial": "CiberNorte",
        "lugar": "mexicali",
        "categorias": ["Ciberseguridad", "Software"],
        "descripcion": (
            "Hardening, respaldo y respuesta a incidentes para comercios de Mexicali. "
            "También hacen limpiezas de malware a distancia."
        ),
    },
    {
        "nombre": "Raúl Pineda",
        "correo": "raul.pineda@example.com",
        "telefono": "6641556670",
        "tipo": TipoPerfilProveedor.persona,
        "tipo_cuenta": "negocio",
        "nombre_comercial": "PixelFix",
        "lugar": "cacho",
        "categorias": ["Hardware", "Soporte técnico"],
        "descripcion": (
            "Cambio de piezas, armado de PCs y formateo a domicilio en Centro y Cacho. "
            "Citas de martes a sábado."
        ),
    },
    {
        "nombre": "Teresa Aguilar",
        "correo": "teresa.aguilar@example.com",
        "telefono": "6462014488",
        "tipo": TipoPerfilProveedor.empresa,
        "tipo_cuenta": "empresa",
        "nombre_comercial": "RedMar Ensenada",
        "lugar": "ensenada_playitas",
        "categorias": ["Redes", "Ciberseguridad"],
        "descripcion": (
            "Wi-Fi de hotel, cámaras y cableado en Ensenada y la costa. Trabajos de 16 a 64 puntos."
        ),
    },
    {
        "nombre": "Diego Llamas",
        "correo": "diego.llamas@example.com",
        "telefono": "6643002211",
        "tipo": TipoPerfilProveedor.empresa,
        "tipo_cuenta": "empresa",
        "nombre_comercial": "SoftCosta",
        "lugar": "rio",
        "categorias": ["Software", "Soporte técnico"],
        "descripcion": (
            "Instalación de sistemas de oficina, Punto de Venta y soporte remoto para PyMEs "
            "de Tijuana y Mexicali."
        ),
    },
    {
        "nombre": "Ivette Solano",
        "correo": "ivette.solano@example.com",
        "telefono": "6651043388",
        "tipo": TipoPerfilProveedor.persona,
        "tipo_cuenta": "negocio",
        "nombre_comercial": "TecateBytes",
        "lugar": "tecate",
        "categorias": ["Hardware", "Software"],
        "descripcion": (
            "Soporte a domicilio en Tecate: laptops, formateo y redes de casa. Una sola persona."
        ),
    },
    {
        "nombre": "Gonzalo Parra",
        "correo": "gonzalo.parra@example.com",
        "telefono": "6647770199",
        "tipo": TipoPerfilProveedor.empresa,
        "tipo_cuenta": "empresa",
        "nombre_comercial": "ServiRápido BC",
        "lugar": "otay",
        "categorias": ["Soporte técnico", "Hardware"],
        "descripcion": (
            "Prometían visitas el mismo día en Otay. Tres sanciones; el perfil quedó bloqueado."
        ),
    },
]

STAFF: list[dict[str, Any]] = [
    {
        "empresa": PROVEEDOR_CORREO,
        "nombre": "Karla Méndez",
        "correo": "karla.mendez@example.com",
        "telefono": "6642220190",
        "funcion": FuncionProveedor.administrativo,
    },
    {
        "empresa": PROVEEDOR_CORREO,
        "nombre": "Gerardo Núñez",
        "correo": TECNICO_CORREO,
        "telefono": "6643334481",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": PROVEEDOR_CORREO,
        "nombre": "Iván Beltrán",
        "correo": "ivan.beltran@example.com",
        "telefono": "6643334482",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": PROVEEDOR_CORREO,
        "nombre": "Rosa Palacios",
        "correo": "rosa.palacios@example.com",
        "telefono": "6643334483",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": PROVEEDOR2_CORREO,
        "nombre": "Marcos Peña",
        "correo": "marcos.pena@example.com",
        "telefono": "6642337743",
        "funcion": FuncionProveedor.administrativo,
    },
    {
        "empresa": PROVEEDOR2_CORREO,
        "nombre": "Elena Ruiz",
        "correo": "elena.ruiz@example.com",
        "telefono": "6642337742",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": PROVEEDOR2_CORREO,
        "nombre": "Nadia Solís",
        "correo": "nadia.solis@example.com",
        "telefono": "6642337744",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": "sergio.castaneda@example.com",
        "nombre": "Joel Navarro",
        "correo": "joel.navarro@example.com",
        "telefono": "6461783342",
        "funcion": FuncionProveedor.administrativo,
    },
    {
        "empresa": "sergio.castaneda@example.com",
        "nombre": "Diana Ortiz",
        "correo": "diana.ortiz@example.com",
        "telefono": "6461783341",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": "alma.robles@example.com",
        "nombre": "Valeria Cruz",
        "correo": "valeria.cruz@example.com",
        "telefono": "6864410093",
        "funcion": FuncionProveedor.administrativo,
    },
    {
        "empresa": "alma.robles@example.com",
        "nombre": "Tomás Ríos",
        "correo": "tomas.rios@example.com",
        "telefono": "6864410094",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": "teresa.aguilar@example.com",
        "nombre": "Hilda Campos",
        "correo": "hilda.campos@example.com",
        "telefono": "6462014489",
        "funcion": FuncionProveedor.administrativo,
    },
    {
        "empresa": "teresa.aguilar@example.com",
        "nombre": "Erick Molina",
        "correo": "erick.molina@example.com",
        "telefono": "6462014490",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": "diego.llamas@example.com",
        "nombre": "Pamela Ibarra",
        "correo": "pamela.ibarra@example.com",
        "telefono": "6643002212",
        "funcion": FuncionProveedor.administrativo,
    },
    {
        "empresa": "diego.llamas@example.com",
        "nombre": "César Duarte",
        "correo": "cesar.duarte@example.com",
        "telefono": "6643002213",
        "funcion": FuncionProveedor.tecnico,
    },
    {
        "empresa": "gonzalo.parra@example.com",
        "nombre": "Leticia Ramos",
        "correo": "leticia.ramos@example.com",
        "telefono": "6647770200",
        "funcion": FuncionProveedor.administrativo,
    },
    {
        "empresa": "gonzalo.parra@example.com",
        "nombre": "Hugo Salas",
        "correo": "hugo.salas@example.com",
        "telefono": "6647770201",
        "funcion": FuncionProveedor.tecnico,
    },
]

FICHAS_EQUIPO: dict[str, tuple[TipoEquipoComputo, str | None, str | None]] = {
    'MacBook Air 13" M2': (TipoEquipoComputo.laptop, "Apple", 'MacBook Air 13" M2'),
    "iPad de mostrador (9ª gen)": (TipoEquipoComputo.otro, "Apple", "iPad 9ª gen"),
    "Impresora Brother HL-L2460DW": (TipoEquipoComputo.impresora, "Brother", "HL-L2460DW"),
    "Dell Latitude 5540 (almacén)": (TipoEquipoComputo.laptop, "Dell", "Latitude 5540"),
    "Switch TP-Link 8 puertos (recepción)": (TipoEquipoComputo.red, "TP-Link", "TL-SG108"),
    "Dell OptiPlex (diseño de menú)": (TipoEquipoComputo.desktop, "Dell", "OptiPlex 3090"),
    "NAS Synology DS223 (café)": (TipoEquipoComputo.red, "Synology", "DS223"),
    "HP Pavilion 15-eh (café Rosarito)": (TipoEquipoComputo.laptop, "HP", "Pavilion 15-eh"),
    "HP ProDesk caja 2 (Playas)": (TipoEquipoComputo.desktop, "HP", "ProDesk 400 G9"),
    "Lenovo ThinkPad E14 Gen 5": (TipoEquipoComputo.laptop, "Lenovo", "ThinkPad E14 Gen 5"),
    "Monitor Dell P2422H": (TipoEquipoComputo.otro, "Dell", "P2422H"),
    "NAS Synology DS223": (TipoEquipoComputo.red, "Synology", "DS223"),
    "ThinkPad de caja (SoftRestaurant)": (TipoEquipoComputo.laptop, "Lenovo", "ThinkPad E14"),
    "HP ProDesk 400 G9 (caja 1)": (TipoEquipoComputo.desktop, "HP", "ProDesk 400 G9"),
    "HP ProDesk 400 G9 (caja 2)": (TipoEquipoComputo.desktop, "HP", "ProDesk 400 G9"),
    "Access Point Ubiquiti U6-Lite": (TipoEquipoComputo.red, "Ubiquiti", "U6-Lite"),
    "Servidor Dell PowerEdge T150": (TipoEquipoComputo.desktop, "Dell", "PowerEdge T150"),
    "Impresora fiscal Epson TM-T88": (TipoEquipoComputo.impresora, "Epson", "TM-T88VI"),
    "MacBook Pro 14 M3 (despacho)": (TipoEquipoComputo.laptop, "Apple", "MacBook Pro 14 M3"),
    "Firewall FortiGate 40F": (TipoEquipoComputo.red, "Fortinet", "FortiGate 40F"),
    "PC contable HP EliteDesk": (TipoEquipoComputo.desktop, "HP", "EliteDesk 800 G9"),
    "Servidor expediente clínico": (TipoEquipoComputo.desktop, "Dell", "PowerEdge R250"),
    "NVR Hikvision 8 canales": (TipoEquipoComputo.red, "Hikvision", "DS-7608NI"),
    "Laptop consultorio 1": (TipoEquipoComputo.laptop, "Lenovo", "ThinkBook 15"),
    "ThinkPad T14 (Andrés)": (TipoEquipoComputo.laptop, "Lenovo", "ThinkPad T14 Gen 4"),
    "AP lobby Hotel Mar": (TipoEquipoComputo.red, "Ubiquiti", "U6-Pro"),
    "Cámara lobby 1": (TipoEquipoComputo.otro, "Hikvision", "DS-2CD2143"),
    "Cámara estacionamiento hotel": (TipoEquipoComputo.otro, "Hikvision", "DS-2CD2343"),
    "PC refacciones (caja)": (TipoEquipoComputo.desktop, "Lenovo", "ThinkCentre M70s"),
    "Escáner de códigos Honeywell": (TipoEquipoComputo.otro, "Honeywell", "Voyager 1250g"),
    "Repetidor patio del taller": (TipoEquipoComputo.red, "TP-Link", "RE315"),
    "PC caja farmacia": (TipoEquipoComputo.desktop, "HP", "ProDesk 400"),
    "Laptop recetas (farmacia)": (TipoEquipoComputo.laptop, "Acer", "Aspire 5"),
    "PC casa Miguel": (TipoEquipoComputo.desktop, "Dell", "Inspiron 3880"),
    "Laptop personal Miguel": (TipoEquipoComputo.laptop, "HP", "14-dq"),
    "PC aula 01": (TipoEquipoComputo.desktop, "HP", "ProDesk 400 G9"),
    "PC aula 02": (TipoEquipoComputo.desktop, "HP", "ProDesk 400 G9"),
    "Switch PoE 24 puertos (laboratorio)": (TipoEquipoComputo.red, "TP-Link", "TL-SG2428P"),
    "Caja abarrotes (POS)": (TipoEquipoComputo.desktop, "Dell", "OptiPlex 3080"),
    "Laptop Irene": (TipoEquipoComputo.laptop, "Asus", "VivoBook 15"),
    "NAS Synology DS423 (cuarto frío)": (TipoEquipoComputo.red, "Synology", "DS423"),
    "Cámara cuarto frío 1": (TipoEquipoComputo.otro, "Hikvision", "DS-2CD2343"),
    "Cámara cuarto frío 2": (TipoEquipoComputo.otro, "Hikvision", "DS-2CD2343"),
}

EQUIPOS_POR_CORREO: dict[str, list[str]] = {
    CLIENTE_CORREO: [
        'MacBook Air 13" M2',
        "iPad de mostrador (9ª gen)",
        "Impresora Brother HL-L2460DW",
        "Dell Latitude 5540 (almacén)",
        "Switch TP-Link 8 puertos (recepción)",
        "Dell OptiPlex (diseño de menú)",
        "NAS Synology DS223 (café)",
        "HP Pavilion 15-eh (café Rosarito)",
        "HP ProDesk caja 2 (Playas)",
    ],
    "rodrigo.salinas@example.com": [
        "Lenovo ThinkPad E14 Gen 5",
        "Monitor Dell P2422H",
        "NAS Synology DS223",
        "ThinkPad de caja (SoftRestaurant)",
    ],
    "patricia.nunez@example.com": [
        "HP ProDesk 400 G9 (caja 1)",
        "HP ProDesk 400 G9 (caja 2)",
        "Impresora Brother HL-L2460DW",
        "Access Point Ubiquiti U6-Lite",
        "Servidor Dell PowerEdge T150",
        "Impresora fiscal Epson TM-T88",
    ],
    "javier.morales@example.com": [
        "MacBook Pro 14 M3 (despacho)",
        "Firewall FortiGate 40F",
        "PC contable HP EliteDesk",
    ],
    "lucia.herrera@example.com": [
        "Servidor expediente clínico",
        "NVR Hikvision 8 canales",
        "Laptop consultorio 1",
    ],
    "andres.vega@example.com": [
        "ThinkPad T14 (Andrés)",
    ],
    "fabiola.mendez@example.com": [
        "AP lobby Hotel Mar",
        "Cámara lobby 1",
        "Cámara estacionamiento hotel",
    ],
    "hector.padilla@example.com": [
        "PC refacciones (caja)",
        "Escáner de códigos Honeywell",
        "Repetidor patio del taller",
    ],
    "sofia.rangel@example.com": [
        "PC caja farmacia",
        "Laptop recetas (farmacia)",
        "Impresora Brother HL-L2460DW",
    ],
    "miguel.soto@example.com": [
        "PC casa Miguel",
        "Laptop personal Miguel",
    ],
    "carmen.ibarra@example.com": [
        "PC aula 01",
        "PC aula 02",
        "Switch PoE 24 puertos (laboratorio)",
    ],
    "bruno.castanos@example.com": [
        "Caja abarrotes (POS)",
    ],
    "irene.paredes@example.com": [
        "Laptop Irene",
    ],
    "paola.duran@example.com": [
        "NAS Synology DS423 (cuarto frío)",
        "Cámara cuarto frío 1",
        "Cámara cuarto frío 2",
    ],
}

# Títulos que ya arma `asegurar_casos_demo` (no repetir).
TITULOS_DEMO = (
    "La red de recepción se cae cada tarde",
    "Laptop del almacén no enciende",
    "Formatear e instalar Windows 11 en caja 2",
    "Limpieza y respaldo del NAS de la oficina",
    "Cambio de fuente en la PC de diseño",
    "Instalar repetidor Wi-Fi en la bodega de Otay",
    "La impresora del mostrador sigue sacando hojas en blanco",
    "No se presentó el técnico el martes en Playas",
    "Revisión de cámaras en el estacionamiento",
)

CASOS_EXTRA: list[dict[str, Any]] = [
    {
        "clave": "El punto de venta de Otay se congela al cobrar",
        "cliente": "rodrigo.salinas@example.com",
        "proveedor": PROVEEDOR_CORREO,
        "tecnico": TECNICO_CORREO,
        "categoria": "Software",
        "lugar": "otay",
        "sintoma": "lento",
        "descripcion": (
            "Tenemos SoftRestaurant en una Lenovo ThinkPad. Al meter un pedido de más de ocho "
            "platillos se congela y hay que reiniciar. Pasa sobre todo en la hora de comida."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "equipos": ["ThinkPad de caja (SoftRestaurant)"],
    },
    {
        "clave": "Instalar Windows y el sistema de almacén en Mexicali",
        "cliente": "patricia.nunez@example.com",
        "proveedor": PROVEEDOR_CORREO,
        "proveedor_b": PROVEEDOR2_CORREO,
        "tecnico": TECNICO_CORREO,
        "categoria": "Software",
        "lugar": "mexicali",
        "descripcion": (
            "Son dos HP ProDesk de caja en el Centro Cívico. Pedimos formateo, Windows 11 y dejar "
            "el sistema de almacén (Aspel SAE) con la impresora Brother del mostrador."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "segunda_cotizacion": True,
        "texto_cotizacion": (
            "Formateo de las dos PCs, Windows 11 Pro, Aspel SAE 8.0 y prueba de tickets. "
            "No incluye licencias."
        ),
        "costo": "4800.00",
        "condiciones": "Dos días en sitio en Mexicali. Viáticos incluidos. Licencias las pone el cliente.",
        "texto_cotizacion_b": "Solo cableado e impresión de red; el software lo deja otro proveedor.",
        "costo_b": "2100.00",
        "condiciones_b": "Un día. No incluye instalación de Aspel.",
        "equipos": ["HP ProDesk 400 G9 (caja 1)", "HP ProDesk 400 G9 (caja 2)"],
    },
    {
        "clave": "Cambio de disco en la ThinkPad de Ensenada",
        "cliente": "rodrigo.salinas@example.com",
        "proveedor": "sergio.castaneda@example.com",
        "tecnico": "diana.ortiz@example.com",
        "categoria": "Hardware",
        "lugar": "ensenada",
        "descripcion": (
            "Lenovo ThinkPad E14 de un colaborador que trabaja entre Otay y Ensenada. El disco "
            "está al 98 % y Windows ya avisa. Pedimos SSD de 1 TB y clonar lo que se pueda."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.en_curso,
        "texto_cotizacion": "Clonado a SSD NVMe 1 TB y reinstalación de apps de oficina.",
        "costo": "3900.00",
        "condiciones": "Incluye pieza Kingston NV2 1 TB. Entrega en 48 h.",
        "equipos": ["Lenovo ThinkPad E14 Gen 5"],
    },
    {
        "clave": "Reparar la laptop del café en Rosarito",
        "cliente": CLIENTE_CORREO,
        "proveedor": NEGOCIO_CORREO,
        "tecnico": NEGOCIO_CORREO,
        "categoria": "Hardware",
        "lugar": "rosarito",
        "dirigida": True,
        "descripcion": (
            "Es una HP Pavilion que usamos para el menú y Square. Se mojó un poco de café en el "
            "teclado; ahora algunas teclas no responden y el click del trackpad está loco."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "texto_cotizacion": "Limpieza de teclado, cambio de membrana y prueba de Square.",
        "costo": "1350.00",
        "condiciones": "Recolección en el café. Entrega al día siguiente. No incluye pantalla.",
        "tipo_informe": TipoHistorial.cambio_de_pieza,
        "detalle_pieza": "Membrana de teclado HP Pavilion 15-eh (español latinoamérica)",
        "texto_informe": (
            "Se desarmó, se limpió el derrame y se cambió la membrana del teclado. Square abrió "
            "sin problema. Las teclas A, S, D y espacio ya responden. Se recomendó no dejar el "
            "vaso sobre el equipo."
        ),
        "comentario_calificacion": "Nora recogió a las 10 y al otro día ya estaba. El teclado quedó bien.",
        "equipos": ["HP Pavilion 15-eh (café Rosarito)"],
    },
    {
        "clave": "Poner cámaras y Wi-Fi en el local de La Mesa",
        "cliente": "patricia.nunez@example.com",
        "proveedor": "omar.quiroz@example.com",
        "tecnico": "omar.quiroz@example.com",
        "categoria": "Redes",
        "lugar": "mesa",
        "descripcion": (
            "Local chico en Díaz Ordaz. Queremos dos cámaras al frente y un Wi-Fi que alcance al "
            "almacén de atrás. Hoy solo hay un módem Telmex en el mostrador."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.pendiente,
        "texto_cotizacion": (
            "Dos cámaras TP-Link Tapo C310, un repetidor RE315 y tendido de 25 m de cable. "
            "Configuración en la app del dueño."
        ),
        "costo": "4200.00",
        "condiciones": "Incluye aparatos. Cita de 4 horas un sábado por la mañana.",
        "equipos": ["Access Point Ubiquiti U6-Lite"],
    },
    {
        "clave": "El iPad del menú no carga las fotos",
        "cliente": CLIENTE_CORREO,
        "proveedor": NEGOCIO_CORREO,
        "tecnico": NEGOCIO_CORREO,
        "categoria": "Soporte técnico",
        "lugar": "playas",
        "dirigida": True,
        "sintoma": "lento",
        "descripcion": (
            "El iPad de mostrador tarda minutos en abrir el PDF del menú. Ya se reinició y se "
            "liberó espacio. Queremos a Nora otra vez; ya nos arregló el teclado de la Pavilion."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "equipos": ["iPad de mostrador (9ª gen)"],
    },
    {
        "clave": "La térmica de tickets atasca el papel",
        "cliente": CLIENTE_CORREO,
        "proveedor": "raul.pineda@example.com",
        "proveedor_b": NEGOCIO_CORREO,
        "categoria": "Hardware",
        "lugar": "playas",
        "descripcion": (
            "La Brother del mostrador jala dos hojas y el ticket sale cortado. Cambiamos el rollo "
            "y no cambió. El café abre a las 7 y no podemos cobrar con ticket."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "segunda_cotizacion": True,
        "texto_cotizacion": "Limpieza de rodillo, calibración y prueba de 30 tickets.",
        "costo": "850.00",
        "condiciones": "Visita mañana entre 8 y 10. Pieza de rodillo aparte si está cuarteado.",
        "plazo_inicio_horas": 24,
        "texto_cotizacion_b": "Recojo, arreglo en taller y dejo una térmica prestada.",
        "costo_b": "1100.00",
        "condiciones_b": "Recolección hoy. Entrega al día siguiente.",
        "equipos": ["Impresora Brother HL-L2460DW"],
    },
    {
        "clave": "Auditoría de red en Clínica Santa Fe",
        "cliente": "lucia.herrera@example.com",
        "proveedor": PROVEEDOR2_CORREO,
        "proveedor_b": "teresa.aguilar@example.com",
        "categoria": "Ciberseguridad",
        "lugar": "hipodromo",
        "descripcion": (
            "Queremos un informe de la red de consultorios: VLANs, Wi-Fi de pacientes y el NVR. "
            "Hace un mes un consultorio se conectó a la red de expediente por error."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "segunda_cotizacion": True,
        "texto_cotizacion": "Levantamiento, segmentación de tres VLANs y reporte de 8 páginas.",
        "costo": "18500.00",
        "condiciones": "Dos días en sitio. No incluye cambio de switch.",
        "plazo_inicio_horas": 48,
        "texto_cotizacion_b": "Auditoría de Wi-Fi y cámaras; el expediente lo deja otro proveedor.",
        "costo_b": "9600.00",
        "condiciones_b": "Un día. Informe de cobertura y passwords del NVR.",
        "equipos": ["NVR Hikvision 8 canales", "Servidor expediente clínico"],
    },
    {
        "clave": "El servidor de expediente clínico va lento",
        "cliente": "lucia.herrera@example.com",
        "proveedor": "diego.llamas@example.com",
        "tecnico": "cesar.duarte@example.com",
        "categoria": "Software",
        "lugar": "hipodromo",
        "sintoma": "lento",
        "descripcion": (
            "El expediente (software local) tarda 40 segundos en abrir una receta. Pasa desde el "
            "viernes. Los consultorios se quejan en la hora pico de 11 a 13."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.en_curso,
        "texto_cotizacion": "Diagnóstico remoto, índices de SQL y prueba de 20 recetas.",
        "costo": "3200.00",
        "condiciones": "Remoto. Si hay que ir al sitio, se avisa el mismo día.",
        "plazo_inicio_horas": 24,
        "modalidad": ModalidadServicio.remoto,
        "equipos": ["Servidor expediente clínico"],
    },
    {
        "clave": "Formatear las PCs del aula de cómputo",
        "cliente": "carmen.ibarra@example.com",
        "proveedor": PROVEEDOR_CORREO,
        "tecnico": "rosa.palacios@example.com",
        "categoria": "Software",
        "lugar": "mesa",
        "descripcion": (
            "Son doce HP ProDesk del aula. Pedimos Windows 11 Education, Office y el software de "
            "Cisco Packet Tracer. Quisiéramos dejar dos de muestra primero (aula 01 y 02)."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "texto_cotizacion": "Imagen maestra, clonado de las doce y prueba de Packet Tracer.",
        "costo": "9200.00",
        "condiciones": "Fin de semana. Licencias las pone la escuela.",
        "plazo_inicio_horas": 72,
        "equipos": ["PC aula 01", "PC aula 02"],
    },
    {
        "clave": "Cableado de 24 puntos en el Hotel Mar de Cortez",
        "cliente": "fabiola.mendez@example.com",
        "proveedor": "teresa.aguilar@example.com",
        "tecnico": "erick.molina@example.com",
        "categoria": "Redes",
        "lugar": "ensenada_playitas",
        "descripcion": (
            "El ala nueva no tiene red. Pedimos 24 puntos, rack de 12U y un UPS. El Wi-Fi de "
            "huéspedes se cae cuando hay más de 40 teléfonos."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.pendiente,
        "texto_cotizacion": "24 puntos Cat6, rack, UPS 1.5 kVA y dos U6-Pro.",
        "costo": "24800.00",
        "condiciones": "Tres días. Incluye canaleta. No incluye obra civil.",
        "plazo_inicio_horas": 48,
        "equipos": ["AP lobby Hotel Mar"],
    },
    {
        "clave": "Ransomware en la farmacia del puerto",
        "cliente": "sofia.rangel@example.com",
        "proveedor": "alma.robles@example.com",
        "tecnico": "tomas.rios@example.com",
        "categoria": "Ciberseguridad",
        "lugar": "ensenada",
        "sintoma": "virus",
        "descripcion": (
            "El lunes la PC de caja mostró un recuadro pidiendo bitcoin. No pagamos. El inventario "
            "está en un Excel del disco C. Hay un respaldo de hace tres semanas en USB."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.pendiente_historial,
        "texto_cotizacion": "Aislamiento, restauración desde USB y endurecimiento de Windows.",
        "costo": "5400.00",
        "condiciones": "Inicio el mismo día. Remoto primero; si no, viaje a Ensenada.",
        "plazo_inicio_horas": 24,
        "modalidad": ModalidadServicio.remoto,
        "equipos": ["PC caja farmacia"],
    },
    {
        "clave": "No enciende la PC de refacciones",
        "cliente": "hector.padilla@example.com",
        "proveedor": "alma.robles@example.com",
        "categoria": "Soporte técnico",
        "lugar": "mexicali_industrial",
        "sintoma": "no_enciende",
        "clasificacion_pendiente": False,
        "descripcion": (
            "La Lenovo de mostrador no da imagen. El LED de power sí prende. El escáner de códigos "
            "sigue bien en el otro equipo. No sabemos si es fuente, disco o Windows."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "equipos": ["PC refacciones (caja)"],
    },
    {
        "clave": "El Wi-Fi del taller no llega al patio",
        "cliente": "hector.padilla@example.com",
        "proveedor": "omar.quiroz@example.com",
        "categoria": "Redes",
        "lugar": "mexicali_industrial",
        "sintoma": "sin_internet",
        "descripcion": (
            "En el patio de servicio no pega la red. Los mecánicos no pueden consultar el catálogo "
            "en la tablet. El repetidor que compramos en el centro comercial no hizo nada."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "texto_cotizacion": "Access Point exterior y tendido de 40 m. Configuración en el módem.",
        "costo": "3800.00",
        "condiciones": "Incluye aparato. Cita de 4 horas un viernes.",
        "equipos": ["Repetidor patio del taller"],
    },
    {
        "clave": "Instalar Ubuntu y Docker en Tecate",
        "cliente": "andres.vega@example.com",
        "proveedor": "ivette.solano@example.com",
        "tecnico": "ivette.solano@example.com",
        "categoria": "Software",
        "lugar": "tecate",
        "descripcion": (
            "Quiero dejar la ThinkPad con Ubuntu 24.04, Docker y VS Code. El Windows se me llenó "
            "de avisos. Trabajo remoto; puedo prestar el equipo un día."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "texto_cotizacion": "Instalación de Ubuntu, Docker, VS Code y respaldo del disco a USB.",
        "costo": "1600.00",
        "condiciones": "Remoto. Si hay que clonar, se recoge en el centro de Tecate.",
        "modalidad": ModalidadServicio.remoto,
        "plazo_inicio_horas": 48,
        "tipo_informe": TipoHistorial.instalacion,
        "texto_informe": (
            "Se instaló Ubuntu 24.04 LTS, Docker Engine y VS Code. El respaldo de 48 GB quedó en "
            "el USB del cliente. Arranque en menos de 20 s. Se explicó apt y docker compose."
        ),
        "comentario_calificacion": "Ivette se conectó a las 9. A mediodía ya podía trabajar.",
        "equipos": ["ThinkPad T14 (Andrés)"],
    },
    {
        "clave": "Cambio de SSD en la laptop del despacho",
        "cliente": "javier.morales@example.com",
        "proveedor": "raul.pineda@example.com",
        "tecnico": "raul.pineda@example.com",
        "categoria": "Hardware",
        "lugar": "rio",
        "descripcion": (
            "La MacBook Pro de 14 se quedó sin espacio y Time Machine falla. Pedimos SSD interno "
            "no aplica; es Apple. En realidad queremos un SSD externo de 2 TB y reorganizar discos."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "texto_cotizacion": "SSD externo 2 TB, migración de archivos y Time Machine nuevo.",
        "costo": "6500.00",
        "condiciones": "Incluye disco Samsung T9. Cita de 3 horas en el despacho.",
        "tipo_informe": TipoHistorial.cambio_de_pieza,
        "detalle_pieza": "Samsung T9 2 TB USB-C",
        "texto_informe": (
            "Se migraron 1.1 TB al T9 y se dejó Time Machine en un disco aparte de 4 TB del cliente. "
            "La Mac arranca con 180 GB libres. Se etiquetaron los discos."
        ),
        "comentario_calificacion": "Raúl llegó puntual y explicó qué quedó en cada disco.",
        "equipos": ["MacBook Pro 14 M3 (despacho)"],
    },
    {
        "clave": "Revisión de firewall Fortinet del despacho",
        "cliente": "javier.morales@example.com",
        "proveedor": "alma.robles@example.com",
        "tecnico": "tomas.rios@example.com",
        "categoria": "Ciberseguridad",
        "lugar": "rio",
        "descripcion": (
            "El FortiGate 40F dejó de actualizar firmas. El contador entra por VPN y a veces no "
            "pasa. Pedimos revisión y dejar reglas mínimas para ContPAQ y correo."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "auto",
        "texto_cotizacion": "Actualización de firmware, VPN y reglas para ContPAQ.",
        "costo": "8900.00",
        "condiciones": "Medio día en sitio. Licencia FortiCare la pone el cliente.",
        "tipo_informe": TipoHistorial.mantenimiento,
        "texto_informe": (
            "Firmware 7.2.8, VPN SSL de nuevo y reglas para ContPAQ y Microsoft 365. Las firmas "
            "ya corren. Se dejó un usuario de respaldo en un sobre."
        ),
        "equipos": ["Firewall FortiGate 40F"],
    },
    {
        "clave": "Montaje de rack y UPS en Distribuidora del Pacífico",
        "cliente": "patricia.nunez@example.com",
        "proveedor": PROVEEDOR_CORREO,
        "tecnico": TECNICO_CORREO,
        "categoria": "Redes",
        "lugar": "mexicali",
        "descripcion": (
            "El servidor T150 está en el piso de la oficina. Queremos rack de 18U, UPS y dejar el "
            "switch y el AP ordenados. Hay cortes de luz dos veces por semana."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "texto_cotizacion": "Rack 18U, UPS 3 kVA, tendido y etiquetado de 12 patch.",
        "costo": "28600.00",
        "condiciones": "Incluye rack y UPS. Dos días en Mexicali. Viáticos incluidos.",
        "plazo_inicio_horas": 72,
        "tipo_informe": TipoHistorial.instalacion,
        "texto_informe": (
            "Se ancló el rack, se subió el T150 y el switch. El UPS sostuvo 18 minutos en prueba. "
            "Etiquetado de 12 puntos. El AP U6-Lite quedó a 2.4 m del techo de almacén."
        ),
        "comentario_calificacion": "Gerardo dejó el cuarto de comunicaciones usable. Se ve profesional.",
        "equipos": ["Servidor Dell PowerEdge T150", "Access Point Ubiquiti U6-Lite"],
    },
    {
        "clave": "Backup en la nube de la escuela",
        "cliente": "carmen.ibarra@example.com",
        "proveedor": "diego.llamas@example.com",
        "tecnico": "cesar.duarte@example.com",
        "categoria": "Software",
        "lugar": "mesa",
        "descripcion": (
            "Queremos respaldar las calificaciones (Excel y un Access viejo) a OneDrive de la "
            "cuenta institucional. Hoy solo hay un disco USB en la dirección."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.en_curso,
        "texto_cotizacion": "Migración a OneDrive, permisos por carpeta y prueba de restauración.",
        "costo": "2700.00",
        "condiciones": "Remoto. Reunión con la directora al cerrar.",
        "modalidad": ModalidadServicio.remoto,
        "equipos": ["PC aula 01"],
    },
    {
        "clave": "Las cámaras del hotel no graban de noche",
        "cliente": "fabiola.mendez@example.com",
        "proveedor": "teresa.aguilar@example.com",
        "tecnico": "erick.molina@example.com",
        "categoria": "Redes",
        "lugar": "ensenada_playitas",
        "descripcion": (
            "Las dos cámaras del estacionamiento se ponen negras a las 19:00. De día se ven bien. "
            "El NVR dice que graban, pero al reproducir no hay imagen."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.en_curso,
        "reclamacion": "abierta",
        "categoria_reclamacion": CategoriaReclamacion.estancado_en_curso,
        "motivo_reclamacion": (
            "El técnico vino el lunes, dijo que era el IR y que volvía el martes con lentes. "
            "Hoy es jueves y nadie avisó. El estacionamiento sigue sin grabar de noche."
        ),
        "texto_cotizacion": "Revisión de IR, realineación y prueba nocturna de 2 horas.",
        "costo": "2100.00",
        "condiciones": "Visita de noche. Lentes aparte si están quemados.",
        "equipos": ["Cámara estacionamiento hotel"],
    },
    {
        "clave": "Mudanza de oficina: ya no se necesita el cableado",
        "cliente": "javier.morales@example.com",
        "proveedor": PROVEEDOR_CORREO,
        "categoria": "Redes",
        "lugar": "rio",
        "descripcion": (
            "Íbamos a pedir 8 puntos más en el despacho, pero el contrato del local no se renovó. "
            "Cancelamos antes de que alguien aceptara."
        ),
        "estado_solicitud": EstadoSolicitud.cancelada,
        "equipos": [],
    },
    {
        "clave": "Antivirus en la caja de los abarrotes",
        "cliente": "bruno.castanos@example.com",
        "proveedor": "alma.robles@example.com",
        "categoria": "Ciberseguridad",
        "lugar": "libertad",
        "sintoma": "virus",
        "descripcion": (
            "La Dell de caja se llena de avisos de sorteos. El hermano le instaló un antivirus de "
            "esos que saltan. Queremos dejar Windows Defender bien y quitar lo demás."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "equipos": ["Caja abarrotes (POS)"],
    },
    {
        "clave": "Instalar un repetidor en casa de Playas",
        "cliente": "miguel.soto@example.com",
        "proveedor": "raul.pineda@example.com",
        "proveedor_b": PROVEEDOR2_CORREO,
        "categoria": "Redes",
        "lugar": "playas",
        "sintoma": "sin_internet",
        "descripcion": (
            "En el cuarto de atrás no pega el Wi-Fi. Es una casa, no un negocio. Quiero un "
            "repetidor o un mesh barato."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "texto_cotizacion": "Mesh de 2 nodos TP-Link Deco y prueba en el cuarto de atrás.",
        "costo": "2400.00",
        "condiciones": "Incluye aparatos. Cita de 2 horas un sábado.",
        "equipos": ["PC casa Miguel"],
    },
    {
        "clave": "Impresora de recetas en la farmacia",
        "cliente": "sofia.rangel@example.com",
        "proveedor": "sergio.castaneda@example.com",
        "tecnico": "diana.ortiz@example.com",
        "categoria": "Soporte técnico",
        "lugar": "ensenada",
        "descripcion": (
            "La Brother deja de verse en la red a media tarde. Reiniciar el AP la revive. Pasa "
            "desde que pusimos el inventario nuevo."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "segunda_cotizacion": True,
        "proveedor_b": "ivette.solano@example.com",
        "texto_cotizacion": "IP fija, cola de impresión y prueba de 50 recetas.",
        "costo": "1400.00",
        "condiciones": "Visita en Ensenada. 24 horas para iniciar.",
        "texto_cotizacion_b": "Revisión remota de drivers; si no, viaje desde Tecate.",
        "costo_b": "1900.00",
        "condiciones_b": "Remoto primero. Viático si hay que ir.",
        "modalidad_b": ModalidadServicio.remoto,
        "equipos": ["Impresora Brother HL-L2460DW"],
    },
    {
        "clave": "Actualizar el NVR de la clínica",
        "cliente": "lucia.herrera@example.com",
        "proveedor": PROVEEDOR2_CORREO,
        "tecnico": "elena.ruiz@example.com",
        "categoria": "Ciberseguridad",
        "lugar": "hipodromo",
        "descripcion": (
            "El NVR Hikvision sigue con la clave de fábrica. Pedimos cambiarla, actualizar firmware "
            "y dejar un usuario por conserje."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "auto",
        "texto_cotizacion": "Firmware, usuarios y prueba de 24 h de grabación.",
        "costo": "1800.00",
        "condiciones": "Incluye realineación de dos cámaras. No incluye cambio de DVR.",
        "texto_informe": (
            "Firmware actual, clave de fábrica fuera, tres usuarios (admin, conserje, gerencia). "
            "Grabación continua 24 h verificada."
        ),
        "equipos": ["NVR Hikvision 8 canales"],
    },
    {
        "clave": "Limpieza de virus en la PC de Miguel",
        "cliente": "miguel.soto@example.com",
        "proveedor": NEGOCIO_CORREO,
        "tecnico": NEGOCIO_CORREO,
        "categoria": "Ciberseguridad",
        "lugar": "playas",
        "sintoma": "virus",
        "descripcion": (
            "La Dell de la casa abre pestañas solas. No es un negocio; es para la tesis. Me "
            "recomendaron a Nora porque vive cerca de Rosarito."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "texto_cotizacion": "Limpieza, Defender y prueba de navegación 40 minutos.",
        "costo": "950.00",
        "condiciones": "En casa. Si hay que formatear, se avisa antes.",
        "texto_informe": (
            "Se quitaron dos barras de Chrome y un programador de tareas raro. Defender quedó "
            "activo. Edge y Chrome sin extensiones dudosas. No hizo falta formatear."
        ),
        "comentario_calificacion": "Barato y claro. Ya no saltan las pestañas.",
        "equipos": ["PC casa Miguel"],
    },
    {
        "clave": "Mantenimiento del teclado que Nora ya reparó",
        "cliente": CLIENTE_CORREO,
        "proveedor": NEGOCIO_CORREO,
        "tecnico": NEGOCIO_CORREO,
        "categoria": "Hardware",
        "lugar": "rosarito",
        "dirigida": True,
        "descripcion": (
            "La Pavilion del café otra vez tiene la tecla espacio dura. No es derrame; parece "
            "polvo de harina. Queremos a Nora, ya conoce el equipo."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.pendiente,
        "texto_cotizacion": "Limpieza profunda de teclado y revisión de membrana.",
        "costo": "700.00",
        "condiciones": "Recolección en el café. Entrega el mismo día si entra en la mañana.",
        "equipos": ["HP Pavilion 15-eh (café Rosarito)"],
    },
    {
        "clave": "El NAS del cuarto frío da alarma SMART",
        "cliente": "paola.duran@example.com",
        "proveedor": PROVEEDOR_CORREO,
        "tecnico": TECNICO_CORREO,
        "categoria": "Hardware",
        "lugar": "otay",
        "descripcion": (
            "El Synology DS423 pitea y DSM marca un disco degradado. Ahí están las bitácoras de "
            "temperatura. No podemos perder la semana."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.en_curso,
        "texto_cotizacion": "Cambio del disco 2, rebuild y respaldo a USB de 4 TB.",
        "costo": "4700.00",
        "condiciones": "Incluye IronWolf 4 TB. Rebuild puede tardar la noche.",
        "tipo_informe": TipoHistorial.cambio_de_pieza,
        "equipos": ["NAS Synology DS423 (cuarto frío)"],
    },
    {
        "clave": "Red de cámaras del cuarto frío",
        "cliente": "paola.duran@example.com",
        "proveedor": PROVEEDOR2_CORREO,
        "proveedor_b": "omar.quiroz@example.com",
        "categoria": "Redes",
        "lugar": "otay",
        "descripcion": (
            "Las dos cámaras se congelan cuando el condensador arranca. Sospechamos caída de "
            "voltaje o PoE corto. Queremos que no se pierda el video de la rampa."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "segunda_cotizacion": True,
        "texto_cotizacion": "Switch PoE dedicado y recableado de 30 m, fuera del circuito del frío.",
        "costo": "6100.00",
        "condiciones": "Incluye switch. Cita de 5 horas un domingo.",
        "texto_cotizacion_b": "Fuente PoE y prueba; si el cable está bien, no se cambia.",
        "costo_b": "2800.00",
        "condiciones_b": "Sin switch nuevo. Si hace falta, se cotiza aparte.",
        "equipos": ["Cámara cuarto frío 1", "Cámara cuarto frío 2"],
    },
    {
        "clave": "Licencias de Windows en la caja de la farmacia",
        "cliente": "sofia.rangel@example.com",
        "proveedor": "diego.llamas@example.com",
        "tecnico": "cesar.duarte@example.com",
        "categoria": "Software",
        "lugar": "ensenada",
        "descripcion": (
            "Windows 10 Home de caja ya no recibe parches y el inventario pide 11. Pedimos dejar "
            "Windows 11 Pro y el software de farmacia (Alten) corriendo."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "texto_cotizacion": "Upgrade a Windows 11 Pro, drivers y prueba de Alten.",
        "costo": "2200.00",
        "condiciones": "Remoto. Licencia la pone el cliente. 48 h para iniciar.",
        "modalidad": ModalidadServicio.remoto,
        "plazo_inicio_horas": 48,
        "texto_informe": (
            "Windows 11 Pro quedó activado. Alten abre, imprime recetas y el inventario coincidió "
            "en una muestra de 30 SKU. Se dejó un punto de restauración."
        ),
        "comentario_calificacion": "César no tuvo que venir. En dos horas quedó.",
        "equipos": ["PC caja farmacia"],
    },
    {
        "clave": "Switch PoE para el laboratorio de redes",
        "cliente": "carmen.ibarra@example.com",
        "proveedor": PROVEEDOR2_CORREO,
        "categoria": "Redes",
        "lugar": "mesa",
        "descripcion": (
            "El laboratorio quiere un switch PoE de 24 para APs de práctica. Hoy usan un de 8 "
            "puertos y se calienta. No es producción; es aula."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "texto_cotizacion": "Suministro e instalación de TL-SG2428P y etiquetado de 16 patch.",
        "costo": "7300.00",
        "condiciones": "Incluye switch. Cita entre semana después de las 14:00.",
        "equipos": ["Switch PoE 24 puertos (laboratorio)"],
    },
    {
        "clave": "El escáner de refacciones tira error en pantalla",
        "cliente": "hector.padilla@example.com",
        "proveedor": "raul.pineda@example.com",
        "categoria": "Hardware",
        "lugar": "mexicali_industrial",
        "sintoma": "error_pantalla",
        "descripcion": (
            "El Honeywell pita y en la PC sale un recuadro de 'dispositivo USB no reconocido'. "
            "Probamos en otra USB y igual. El catálogo no se puede buscar por código."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "equipos": ["Escáner de códigos Honeywell", "PC refacciones (caja)"],
    },
    {
        "clave": "Repetidor barato para los abarrotes",
        "cliente": "bruno.castanos@example.com",
        "proveedor": "omar.quiroz@example.com",
        "tecnico": "omar.quiroz@example.com",
        "categoria": "Redes",
        "lugar": "libertad",
        "descripcion": (
            "Queríamos un repetidor para el cuarto de atrás. El día de la cita había inventario "
            "y no dejamos pasar. Ya no urge."
        ),
        "estado_solicitud": EstadoSolicitud.cancelada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cancelado,
        "texto_cotizacion": "Repetidor RE315 y prueba en el cuarto de carga.",
        "costo": "1200.00",
        "condiciones": "Incluye aparato. Cita de 90 minutos.",
        "equipos": ["Caja abarrotes (POS)"],
    },
    {
        "clave": "Formateo de la laptop de Irene",
        "cliente": "irene.paredes@example.com",
        "proveedor": "raul.pineda@example.com",
        "tecnico": "raul.pineda@example.com",
        "categoria": "Software",
        "lugar": "cacho",
        "descripcion": (
            "La VivoBook iba lenta. Raúl formateó e instaló Windows 11. El trabajo sí se hizo; "
            "después ella abrió reclamación diciendo que le habían borrado fotos que no respaldó."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "reclamacion": "cerrada",
        "categoria_reclamacion": CategoriaReclamacion.alcance_distinto,
        "motivo_reclamacion": (
            "Dijo que el técnico debía haber copiado las fotos de la carpeta Descargas. En la "
            "cotización solo venía formateo. Las fotos no estaban en el USB que ella entregó."
        ),
        "texto_cotizacion": "Formateo, Windows 11 y paquete de oficina. Respaldo solo de lo que esté en el USB.",
        "costo": "1500.00",
        "condiciones": "Sin recuperación de datos del disco. USB lo pone la cliente.",
        "texto_informe": (
            "Formateo limpio, Windows 11 Home y Office. El USB traía 2 GB de documentos; se copiaron. "
            "No había carpeta de fotos. Se explicó antes de borrar el disco."
        ),
        "comentario_calificacion": "El formateo quedó bien. La reclamación no procede.",
        "equipos": ["Laptop Irene"],
    },
    {
        "clave": "ServiRápido no llegó a la bodega de Otay",
        "cliente": "paola.duran@example.com",
        "proveedor": "gonzalo.parra@example.com",
        "tecnico": "hugo.salas@example.com",
        "categoria": "Soporte técnico",
        "lugar": "otay",
        "descripcion": (
            "Iban a revisar el NAS el martes a las 9. Nadie llegó ni contestó el celular. El "
            "servicio se quedó en pendiente."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.pendiente,
        "reclamacion": "cerrada",
        "categoria_reclamacion": CategoriaReclamacion.sin_iniciar,
        "motivo_reclamacion": "No se presentaron el martes ni reprogramaron. El NAS seguía en alarma.",
        "texto_cotizacion": "Diagnóstico del NAS en sitio.",
        "costo": "900.00",
        "condiciones": "Visita en la mañana. Pieza aparte.",
        "equipos": ["NAS Synology DS423 (cuarto frío)"],
    },
    {
        "clave": "ServiRápido dejó el informe vacío en Libertad",
        "cliente": "bruno.castanos@example.com",
        "proveedor": "gonzalo.parra@example.com",
        "tecnico": "hugo.salas@example.com",
        "categoria": "Hardware",
        "lugar": "libertad",
        "descripcion": (
            "Vinieron a soplar la Dell de caja y se fueron. El servicio aparece como pendiente de "
            "informe desde hace una semana."
        ),
        "estado_solicitud": EstadoSolicitud.asignada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.pendiente_historial,
        "reclamacion": "cerrada",
        "categoria_reclamacion": CategoriaReclamacion.informe_pendiente,
        "motivo_reclamacion": "El técnico sopló el gabinete y no subió informe. No hay evidencia del trabajo.",
        "texto_cotizacion": "Limpieza interna y cambio de pasta.",
        "costo": "750.00",
        "condiciones": "En sitio. 60 minutos.",
        "equipos": ["Caja abarrotes (POS)"],
    },
    {
        "clave": "ServiRápido canceló dos veces el mismo arreglo",
        "cliente": "irene.paredes@example.com",
        "proveedor": "gonzalo.parra@example.com",
        "tecnico": "hugo.salas@example.com",
        "categoria": "Soporte técnico",
        "lugar": "cacho",
        "descripcion": (
            "Iban a instalar un antivirus. Cancelaron el viernes y el lunes otra vez. La cliente "
            "ya no quiere trabajar con ellos."
        ),
        "estado_solicitud": EstadoSolicitud.cancelada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cancelado,
        "reclamacion": "cerrada",
        "categoria_reclamacion": CategoriaReclamacion.cancelacion_servicio,
        "motivo_reclamacion": "Cancelaron el servicio dos veces seguidas sin causa de fuerza mayor.",
        "texto_cotizacion": "Instalación de antivirus de pago y prueba.",
        "costo": "800.00",
        "condiciones": "En domicilio. Licencia la pone la cliente.",
        "equipos": ["Laptop Irene"],
    },
    {
        "clave": "AP del lobby se calienta y se apaga",
        "cliente": "fabiola.mendez@example.com",
        "proveedor": "teresa.aguilar@example.com",
        "tecnico": "erick.molina@example.com",
        "categoria": "Hardware",
        "lugar": "ensenada_playitas",
        "descripcion": (
            "El U6-Pro del lobby se apaga a las 14:00 cuando hay sol en el ventanal. Lo "
            "reiniciamos y vuelve dos horas. Los huéspedes se quejan en recepción."
        ),
        "estado_solicitud": EstadoSolicitud.cerrada,
        "con_cotizacion": True,
        "estado_servicio": EstadoServicio.cerrado,
        "con_informe": True,
        "calificacion": "manual",
        "texto_cotizacion": "Reubicación a sombra, PoE inyectado y prueba de 4 horas.",
        "costo": "1650.00",
        "condiciones": "Incluye canaleta corta. No incluye AP nuevo.",
        "tipo_informe": TipoHistorial.mantenimiento,
        "texto_informe": (
            "Se bajó el AP 1.2 m, fuera del sol directo, con inyector PoE. En prueba de 4 h a 35 °C "
            "de ambiente no se apagó. Se dejó registro en recepción."
        ),
        "comentario_calificacion": "Se notó el cambio el mismo día. El Wi-Fi del lobby ya no se cae.",
        "equipos": ["AP lobby Hotel Mar"],
    },
    {
        "clave": "ContPAQ no abre en la PC del despacho",
        "cliente": "javier.morales@example.com",
        "proveedor": "diego.llamas@example.com",
        "tecnico": "cesar.duarte@example.com",
        "categoria": "Software",
        "lugar": "rio",
        "sintoma": "error_pantalla",
        "descripcion": (
            "ContPAQ tira un recuadro de licencia al abrir. Es periodo de declaración. Pedimos "
            "soporte remoto hoy si se puede."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "con_cotizacion": True,
        "texto_cotizacion": "Reactivación de licencia, parche y prueba de un asiento.",
        "costo": "1100.00",
        "condiciones": "Remoto. 24 horas para iniciar. Licencia la pone el cliente.",
        "modalidad": ModalidadServicio.remoto,
        "equipos": ["PC contable HP EliteDesk"],
    },
    {
        "clave": "No estoy seguro qué le pasa a la laptop del consultorio",
        "cliente": "lucia.herrera@example.com",
        "proveedor": PROVEEDOR_CORREO,
        "categoria": "Soporte técnico",
        "lugar": "hipodromo",
        "sintoma": "no_seguro",
        "clasificacion_pendiente": True,
        "descripcion": (
            "La ThinkBook del consultorio 1 a veces no enciende, a veces entra y se pone lenta. "
            "No sabemos si es hardware o Windows. Publicamos en soporte para que lo clasifiquen."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
        "equipos": ["Laptop consultorio 1"],
    },
    {
        "clave": "Instalar cableado de datos en el lobby del Hotel Mar",
        "cliente": "fabiola.mendez@example.com",
        "proveedor": "teresa.aguilar@example.com",
        "categoria": "Redes",
        "lugar": "ensenada_playitas",
        "intencion": "instalar",
        "sintoma": "red",
        "descripcion": (
            "El lobby no tiene puntos de red para el check-in ni para el Wi-Fi de huéspedes. "
            "Pedimos tendido y configuración; aún no hay aparato vinculado."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
    },
    {
        "clave": "Asesoría para comprar laptops del despacho",
        "cliente": "javier.morales@example.com",
        "proveedor": "diego.llamas@example.com",
        "categoria": "Soporte técnico",
        "lugar": "rio",
        "intencion": "asesoria",
        "sintoma": "compras",
        "descripcion": (
            "Queremos cambiar tres equipos del despacho. Pedimos orientación de qué laptop o "
            "licencia conviene; no hay visita de reparación ni aparato vinculado."
        ),
        "estado_solicitud": EstadoSolicitud.abierta,
    },
]

# Participaciones extra (sin cotización) sobre casos ya armados.
PARTICIPACIONES_EXTRA: list[dict[str, str]] = [
    {
        "titulo": "Antivirus en la caja de los abarrotes",
        "proveedor": "alma.robles@example.com",
        "estado": EstadoParticipacion.pendiente.value,
    },
    {
        "titulo": "Antivirus en la caja de los abarrotes",
        "proveedor": PROVEEDOR_CORREO,
        "estado": EstadoParticipacion.rechazada.value,
    },
    {
        "titulo": "Instalar un repetidor en casa de Playas",
        "proveedor": "omar.quiroz@example.com",
        "estado": EstadoParticipacion.rechazada.value,
    },
    {
        "titulo": "El iPad del menú no carga las fotos",
        "proveedor": "raul.pineda@example.com",
        "estado": EstadoParticipacion.vencida.value,
    },
    {
        "titulo": "La red de recepción se cae cada tarde",
        "proveedor": "omar.quiroz@example.com",
        "estado": EstadoParticipacion.pendiente.value,
    },
    {
        "titulo": "No enciende la PC de refacciones",
        "proveedor": "raul.pineda@example.com",
        "estado": EstadoParticipacion.pendiente.value,
    },
    {
        "titulo": "El punto de venta de Otay se congela al cobrar",
        "proveedor": "diego.llamas@example.com",
        "estado": EstadoParticipacion.pendiente.value,
    },
]

ESP32: list[dict[str, Any]] = [
    {"identificador": "NEX-ESP32-POOL-01", "nombre": "Nexora campo · bodega 1"},
    {"identificador": "NEX-ESP32-POOL-02", "nombre": "Nexora campo · bodega 2"},
    {"identificador": "NEX-ESP32-POOL-03", "nombre": "Nexora campo · bodega 3"},
    {
        "identificador": "NEX-ESP32-EMP-01",
        "nombre": "Nexora campo · Nortec",
        "proveedor": PROVEEDOR_CORREO,
        "tokens": 2400,
    },
    {
        "identificador": "NEX-ESP32-CLI-01",
        "nombre": "Nexora campo · Daniela",
        "cliente": CLIENTE_CORREO,
        "tokens": 95,
    },
    {
        "identificador": "NEX-ESP32-NEG-01",
        "nombre": "Nexora campo · Taller Espinoza",
        "proveedor": NEGOCIO_CORREO,
        "tokens": 180,
    },
    {
        "identificador": "NEX-ESP32-EMP-02",
        "nombre": "Nexora campo · CiberNorte",
        "proveedor": "alma.robles@example.com",
        "tokens": 410,
    },
    {
        "identificador": "NEX-ESP32-CLI-02",
        "nombre": "Nexora campo · Pacífico",
        "cliente": "patricia.nunez@example.com",
        "tokens": 60,
    },
]

MARCAS_PERFIL: list[dict[str, Any]] = [
    {
        "correo": "gonzalo.parra@example.com",
        "items": [
            (
                TipoMarca.sancion,
                CodigoMarca.servicio_sin_iniciar,
                "No se presentaron a la visita del NAS en Otay.",
            ),
            (
                TipoMarca.sancion,
                CodigoMarca.informe_no_completado,
                "Dejaron el servicio de Libertad sin informe.",
            ),
            (
                TipoMarca.sancion,
                CodigoMarca.cancelacion_reiterada_servicio,
                "Cancelaron dos veces el antivirus de Cacho.",
            ),
        ],
    },
    {
        "correo": "irene.paredes@example.com",
        "items": [
            (
                TipoMarca.advertencia,
                CodigoMarca.uso_indebido_reclamacion,
                "Reclamó un formateo que sí se hizo según la cotización.",
            ),
            (
                TipoMarca.advertencia,
                CodigoMarca.uso_indebido_reclamacion,
                "Volvió a abrir reclamo por fotos que no entregó en el USB.",
            ),
        ],
    },
]

BAJAS_SOLICITADAS = ("andres.vega@example.com",)

EQUIPOS_INACTIVOS: list[tuple[str, str]] = [
    ("rodrigo.salinas@example.com", "NAS Synology DS223"),
    ("rodrigo.salinas@example.com", "Monitor Dell P2422H"),
]

VINCULOS_DEMO: list[tuple[str, str, str]] = [
    (CLIENTE_CORREO, "Switch TP-Link 8 puertos (recepción)", "La red de recepción se cae cada tarde"),
    (CLIENTE_CORREO, "Dell Latitude 5540 (almacén)", "Laptop del almacén no enciende"),
    (CLIENTE_CORREO, "HP ProDesk caja 2 (Playas)", "Formatear e instalar Windows 11 en caja 2"),
    (CLIENTE_CORREO, "NAS Synology DS223 (café)", "Limpieza y respaldo del NAS de la oficina"),
    (CLIENTE_CORREO, "Dell OptiPlex (diseño de menú)", "Cambio de fuente en la PC de diseño"),
    (CLIENTE_CORREO, "Impresora Brother HL-L2460DW", "La impresora del mostrador sigue sacando hojas en blanco"),
    (CLIENTE_CORREO, "Switch TP-Link 8 puertos (recepción)", "No se presentó el técnico el martes en Playas"),
]


def validar_catalogo() -> None:
    correos = [item["correo"] for item in ADMINS]
    correos += [item["correo"] for item in CLIENTES]
    correos += [item["correo"] for item in PROVEEDORES]
    correos += [item["correo"] for item in STAFF]
    repetidos = [correo for correo in correos if correos.count(correo) > 1]
    if repetidos:
        raise ValueError(f"Correos duplicados en la seed: {sorted(set(repetidos))}")

    titulos = list(TITULOS_DEMO) + [caso["clave"] for caso in CASOS_EXTRA]
    choque = [titulo for titulo in titulos if titulos.count(titulo) > 1]
    if choque:
        raise ValueError(f"Títulos de caso duplicados: {sorted(set(choque))}")

    conocidos = set(correos)
    for caso in CASOS_EXTRA:
        intencion, sintoma = taxonomia_caso_extra(caso)
        if not caso.get("intencion"):
            caso["intencion"] = intencion
        if not caso.get("sintoma"):
            caso["sintoma"] = sintoma
        for campo in ("cliente", "proveedor", "proveedor_b", "tecnico"):
            correo = caso.get(campo)
            if correo and correo not in conocidos:
                raise ValueError(f"El caso '{caso['clave']}' apunta a {campo} desconocido: {correo}")
        if caso.get("lugar") not in LUGARES:
            raise ValueError(f"El caso '{caso['clave']}' usa lugar desconocido: {caso.get('lugar')}")
        for nombre in caso.get("equipos") or []:
            dueno = caso["cliente"]
            if nombre not in EQUIPOS_POR_CORREO.get(dueno, []):
                raise ValueError(f"Equipo '{nombre}' no está en el inventario de {dueno}")
            if nombre not in FICHAS_EQUIPO:
                raise ValueError(f"Falta ficha de equipo: {nombre}")

    for staff in STAFF:
        if staff["empresa"] not in {item["correo"] for item in PROVEEDORES}:
            raise ValueError(f"Staff {staff['correo']} sin empresa {staff['empresa']}")


validar_catalogo()
