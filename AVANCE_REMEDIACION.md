# Avance de remediación: R01–R07

Esta nota registra el estado local de los primeros siete puntos del plan de remediación. Complementa `PLAN_REMEDIACION_LARAVEL.md` y `ISSUES_REMEDIACION_GITHUB.md`; no los reemplaza.

## Estado

- **R01–R03:** completados según el avance registrado en el plan principal.
- **R04 — Revocación de sesiones tras restablecer contraseña:** implementación y pruebas enfocadas completadas. La suite verifica que se revoquen las sesiones anteriores sin afectar a otros usuarios. Falta confirmar que el entorno desplegado use `SESSION_DRIVER=database`.
- **R05 — Contraseña vigente al cambiar el correo:** implementado en el perfil y cubierto por pruebas para contraseña ausente/incorrecta, cambio válido y protección de campos no permitidos.
- **R06 — Fotografías raster validadas:** se permiten JPEG, PNG y WebP con límite de 5 MB; se rechaza contenido no imagen y se protege la ruta almacenada contra manipulación. Las imágenes preexistentes no se borran ni convierten.
- **R07 — Confirmaciones públicas y formato de RUT:** las solicitudes nuevas y duplicadas muestran el mismo mensaje sin ID; los duplicados conservan los contactos originales. El formulario formatea RUT mientras se escribe o pega, conserva K y el cursor; validación y normalización del servidor siguen independientes.

## Verificación local

La suite completa ejecutada antes de R07 pasó con **108 pruebas y 876 aserciones**. Para R07 se verificó:

| Grupo | Resultado |
|---|---:|
| `VehicleCatalogTest` | **35 pruebas, 384 aserciones; todas pasaron** |
| `tests/js/formatRut.test.js` | **3 pruebas; todas pasaron** |
| Pint | Pasó |
| `npm run build` | Pasó |
| `git diff --check` | Pasó |

La suite completa no se volvió a ejecutar después de R07.

## Commits locales

- `5440a9f` — Restringe fotos de vehículos a formatos raster validados (R06).
- `ea16102` — Corrige preparación de sesiones en pruebas de reset (ajuste de pruebas de R04).
- `fabf18c` — Exige contraseña vigente al cambiar correo del perfil (R05).

En la comprobación actual, `dev` y la referencia local `origin/dev` están alineadas (0 commits adelante/atrás). Los cambios de R07 y esta nota todavía no tienen commit.

## Pendiente antes de considerar verificado el despliegue

1. Confirmar en el entorno desplegado que `SESSION_DRIVER=database` y que la revocación de sesiones funciona allí.
2. Revisar cómo se sirven las imágenes existentes en el almacenamiento desplegado y confirmar que no se ejecuten ni se entreguen con un tipo de contenido inseguro.
3. No se hizo una comprobación manual en navegador de R07 ni una revisión independiente final.

**Siguiente punto de trabajo:** R08 — unificar las reglas de disponibilidad de vehículos atrasados o en mantención.

> Esta nota y los cambios de R07 siguen sin commit.
