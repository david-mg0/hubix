# Cuentas de prueba

Listado de cuentas demo sembradas por Laravel (`php artisan migrate --seed` desde `api/`). Se puede repetir: los seeders son idempotentes.

**Contraseña de todas las cuentas:** `demo12345`

El login en desarrollo abre con el administrador.

| Lugar | Nombre | Perfil / organización | Correo | Teléfono |
|-------|--------|------------------------|--------|----------|
| administrador | Héctor Rivas | — | `admin@example.com` | 6641201847 |
| administrador | Marisol Peña | — | `admin.marisol@example.com` | 6641201848 |
| cliente | Daniela Camacho | persona · café Playas | `cliente@example.com` | 6641854321 |
| cliente | Rodrigo Salinas | persona · restaurante Otay | `rodrigo.salinas@example.com` | 6642781904 |
| cliente | Patricia Núñez | Distribuidora del Pacífico | `patricia.nunez@example.com` | 6865512098 |
| cliente | Javier Morales | persona · despacho Zona Río | `javier.morales@example.com` | 6644012288 |
| cliente | Lucía Herrera | Clínica Santa Fe | `lucia.herrera@example.com` | 6648903344 |
| cliente | Andrés Vega | persona · Tecate (baja solicitada) | `andres.vega@example.com` | 6651120098 |
| cliente | Fabiola Méndez | Hotel Mar de Cortez | `fabiola.mendez@example.com` | 6461782201 |
| cliente | Héctor Padilla | Taller Automotriz Padilla | `hector.padilla@example.com` | 6862201190 |
| cliente | Sofía Rangel | Farmacia del Puerto | `sofia.rangel@example.com` | 6461557788 |
| cliente | Miguel Ángel Soto | persona · Playas | `miguel.soto@example.com` | 6641990021 |
| cliente | Carmen Ibarra | Escuela Técnica Valle | `carmen.ibarra@example.com` | 6643339012 |
| cliente | Bruno Castaños | persona · abarrotes Libertad | `bruno.castanos@example.com` | 6642771450 |
| cliente | Irene Paredes | persona · Cacho (2 advertencias) | `irene.paredes@example.com` | 6645017766 |
| cliente | Paola Durán | Bodega Fría del Este | `paola.duran@example.com` | 6646128830 |
| empresa | Luis Armendáriz | Nortec Sistemas | `proveedor@example.com` | 6642220188 |
| empresa · administrativo | Karla Méndez | Nortec Sistemas | `karla.mendez@example.com` | 6642220190 |
| empresa · técnico | Gerardo Núñez | Nortec Sistemas | `tecnico@example.com` | 6643334481 |
| empresa · técnico | Iván Beltrán | Nortec Sistemas | `ivan.beltran@example.com` | 6643334482 |
| empresa · técnico | Rosa Palacios | Nortec Sistemas | `rosa.palacios@example.com` | 6643334483 |
| empresa | Marta Villalobos | Cableado del Valle | `proveedor2@example.com` | 6642337741 |
| empresa · administrativo | Marcos Peña | Cableado del Valle | `marcos.pena@example.com` | 6642337743 |
| empresa · técnico | Elena Ruiz | Cableado del Valle | `elena.ruiz@example.com` | 6642337742 |
| empresa · técnico | Nadia Solís | Cableado del Valle | `nadia.solis@example.com` | 6642337744 |
| empresa | Sergio Castañeda | Bitácora Informática | `sergio.castaneda@example.com` | 6461783340 |
| empresa · administrativo | Joel Navarro | Bitácora Informática | `joel.navarro@example.com` | 6461783342 |
| empresa · técnico | Diana Ortiz | Bitácora Informática | `diana.ortiz@example.com` | 6461783341 |
| empresa | Alma Robles | CiberNorte | `alma.robles@example.com` | 6864410092 |
| empresa · administrativo | Valeria Cruz | CiberNorte | `valeria.cruz@example.com` | 6864410093 |
| empresa · técnico | Tomás Ríos | CiberNorte | `tomas.rios@example.com` | 6864410094 |
| empresa | Teresa Aguilar | RedMar Ensenada | `teresa.aguilar@example.com` | 6462014488 |
| empresa · administrativo | Hilda Campos | RedMar Ensenada | `hilda.campos@example.com` | 6462014489 |
| empresa · técnico | Erick Molina | RedMar Ensenada | `erick.molina@example.com` | 6462014490 |
| empresa | Diego Llamas | SoftCosta | `diego.llamas@example.com` | 6643002211 |
| empresa · administrativo | Pamela Ibarra | SoftCosta | `pamela.ibarra@example.com` | 6643002212 |
| empresa · técnico | César Duarte | SoftCosta | `cesar.duarte@example.com` | 6643002213 |
| empresa | Gonzalo Parra | ServiRápido BC (bloqueado) | `gonzalo.parra@example.com` | 6647770199 |
| empresa · administrativo | Leticia Ramos | ServiRápido BC (bloqueado) | `leticia.ramos@example.com` | 6647770200 |
| empresa · técnico | Hugo Salas | ServiRápido BC (bloqueado) | `hugo.salas@example.com` | 6647770201 |
| negocio | Nora Espinoza | Taller Espinoza | `negocio@example.com` | 6611042289 |
| negocio | Omar Quiroz | Omar Quiroz — Técnico | `omar.quiroz@example.com` | 6648901123 |
| negocio | Raúl Pineda | PixelFix | `raul.pineda@example.com` | 6641556670 |
| negocio | Ivette Solano | TecateBytes | `ivette.solano@example.com` | 6651043388 |

44 usuarios: 2 administradores, 14 clientes, 7 empresas (alta + 17 cuentas extra) y 4 negocios.

## Atajos de demostración

Estas cinco cuentas son las que usa el arranque local y el login en desarrollo:

| Rol | Correo |
|-----|--------|
| administrador | `admin@example.com` |
| cliente | `cliente@example.com` |
| empresa | `proveedor@example.com` |
| técnico | `tecnico@example.com` |
| negocio | `negocio@example.com` |
