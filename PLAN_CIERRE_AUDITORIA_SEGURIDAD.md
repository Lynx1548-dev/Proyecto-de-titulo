# Plan para cerrar la auditoría de seguridad

**Base:** `auditoria-seguridad/2026-10-19/REPORT.md`, `NEEDS-VALIDATION.md` y `QUALITY-REVIEW.md`.

## Estado

La auditoría está incompleta: no registra vulnerabilidades confirmadas, pero mantiene dos candidatos `needs_validation`, observaciones de calidad sin corregir y comprobaciones dinámicas/de despliegue pendientes. No se debe interpretar la ausencia de hallazgos confirmados como aprobación de seguridad.

## Plan de trabajo

### 1. Preparar un entorno de verificación aislado

- Confirmar un sandbox con red externa bloqueada, recursos limitados, proyecto/toolchain de solo lectura y escritura únicamente en un directorio temporal.
- Usar solo PostgreSQL, cola y capturador de correo desechables y aislados; no utilizar la base local compartida, producción, cuentas reales ni proveedores externos.
- Si no se puede demostrar el aislamiento, no ejecutar la aplicación ni sus pruebas dinámicas. Registrar esas validaciones como bloqueadas y continuar solo con revisión estática y cambios seguros.

### 2. Corregir las observaciones locales Q01–Q03

- **Q01 — Categoría del vehículo:** validar al crear que la categoría corresponda al modelo existente; agregar regresión sin reasignar la categoría de modelos compartidos.
- **Q02 — Pruebas JavaScript:** incluir las suites Node existentes en un comando habitual de verificación, sin agregar dependencias.
- **Q03 — Inactividad de sesión:** completar la fixture de temporizadores y permitir respuestas controladas para cubrir el aviso diferido y las respuestas 401/419.
- Leer y seguir las instrucciones locales de testing antes de implementar las pruebas. Ejecutar únicamente los tests afectados en el entorno aprobado.

### 3. Validar NV01 — Host en enlaces de recuperación

- Confirmar con el propietario el dominio canónico y cómo se configuran los proxies confiables.
- Aplicar la protección mínima compatible con esos datos y cubrir Host canónico y Host ajeno con pruebas.
- En sandbox, usar una cuenta ficticia, completar el flujo normal y capturar el correo localmente; comprobar que el enlace firmado usa el origen correcto.
- Sin dominio confirmado o sin sandbox, no inventar configuración ni marcar el candidato como resuelto.

### 4. Validar NV02 — Acuse condicionado por deduplicación

- Agregar pruebas con datos sintéticos para comparar una solicitud pendiente duplicada con una ausente, verificando respuesta HTTP/flash iguales y preservación de los contactos originales.
- Validar la diferencia de acuse solo con cola y capturador de correo aislados y con procesamiento verificable.
- Antes de cambiar el comportamiento del correo, acordar una mitigación que respete R07/R21 y no facilite spam ni sobrescriba contactos. Si falta esa decisión o una entrega fiable, mantener el candidato abierto.

### 5. Validar concurrencia Q04/Q05

- En PostgreSQL desechable, usar dos procesos e intercalados deterministas para comprobar la carrera y el posible deadlock.
- Observar el resultado, recuperación y efecto en la operación; no inferir un deadlock solo por el orden del código.
- Cambiar el servicio de mantenciones únicamente si se reproduce un problema, preservando inicio inmediato y atomicidad. Sin el entorno aislado, dejar la validación bloqueada.

### 6. Revisar los bloqueos del despliegue

Con configuración sanitizada y evidencia del propietario o de staging, revisar:

- topología de backups/réplicas, permisos, claves, retención y restauración aislada;
- montaje de secretos, docroot y permisos de logs/almacenamiento;
- configuración efectiva de Host/proxies, TLS y precedencia de configuración;
- headers anti-framing y comportamiento del panel autenticado;
- topología de workers/colas y alcance operativo de fallos de concurrencia.

No acceder a producción, secretos, cuentas o endpoints compartidos. Si no se proporciona evidencia, conservar cada unidad como bloqueada.

### 7. Consultar advisories y actualizar el informe

- Consultar advisories actuales de forma dirigida, conforme a R13; no hacer actualizaciones indiscriminadas de dependencias.
- Ejecutar las pruebas pertinentes solo en el entorno aprobado y revisar el diff completo.
- Actualizar el informe local con la evidencia y limitaciones. Cada candidato debe quedar confirmado, descartado con evidencia o explícitamente abierto/bloqueado; separar hallazgos de seguridad, calidad y restricciones de despliegue.

## Criterios de cierre

- Las correcciones de código tienen pruebas de regresión pertinentes y pasan sus verificaciones aplicables.
- Los dos candidatos tienen una disposición basada en evidencia, no en suposiciones.
- Las comprobaciones de infraestructura se cierran con evidencia aportada por el propietario o permanecen marcadas como pendientes.
- No se declara la auditoría completa si persisten validaciones decisivas bloqueadas.

## Datos/decisiones necesarios del propietario

- Dominio canónico del panel y descripción sanitizada de proxies confiables para NV01.
- Confirmación de un entorno sandbox y PostgreSQL desechable con cola/correo capturador para pruebas dinámicas y de concurrencia.
- Decisión de negocio antes de modificar el envío de acuses para duplicados (NV02), respetando R07/R21.
- Configuración sanitizada de staging/despliegue para cerrar los bloqueos operacionales.

**Límites:** no se incluye el uso de producción, destinatarios reales, servicios compartidos, cambios de reglas de negocio sin confirmación ni commits. La regla `/auditoria-seguridad/` del `.gitignore` mantiene local esta copia del informe; no se contemplan otros cambios a ese archivo.
