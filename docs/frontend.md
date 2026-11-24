# 7. Frontend (React + Inertia)

[← Volver al índice](ARCHITECTURE.md)

El frontend React solo cubre el **sitio público**. El panel del personal es Filament/Livewire y no usa React (ver [§8](filament.md)).

## 7.1 Punto de entrada y resolución de páginas

Archivo: `resources/js/app.jsx`.

```jsx
createInertiaApp({
    title: (title) => `${title} - ${appName}`,           // appName = import.meta.env.VITE_APP_NAME || 'Laravel'
    resolve: (name) => resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) { createRoot(el).render(<App {...props} />); },
    progress: { color: '#4B5563' },
})
```

- **Resolución:** `resolvePageComponent` de `laravel-vite-plugin/inertia-helpers`. `import.meta.glob` sin `eager` genera un chunk por página, que se carga de forma diferida.
- **Vista raíz:** `resources/views/app.blade.php` carga `resources/js/app.jsx` **y** `resources/js/Pages/{component}.jsx` de la página actual con `@vite`, para que el primer render no espere otro chunk.
- **Título:** cada página usa `<Head title="…">`. El sufijo sale de `VITE_APP_NAME` en tiempo de build.
- **Layouts:** no hay layouts (ni persistentes ni por página). Cada página monta `<Navbar />` y su `<main>`.
- **SSR:** no está activo. No hay `resources/js/ssr.jsx`, ni entrada `ssr` en `vite.config.js`, ni `config/inertia.php`.
- **Barra de progreso:** la de Inertia, color `#4B5563`.

## 7.2 Generación de URLs

- **Ziggy** (`tightenco/ziggy` 2.6.4): la directiva `@routes` de `app.blade.php` inyecta la lista de rutas y define `window.route()`. Se usa en `Navbar.jsx` (`route('filament.admin.auth.login')`), `Pages/Auth/ConfirmPassword.jsx` y `Pages/Auth/VerifyEmail.jsx`. `jsconfig.json` declara el alias `ziggy-js` → `vendor/tightenco/ziggy`, pero ningún archivo lo importa.
- **URLs literales:** la mayoría de las navegaciones usan rutas escritas a mano: `'/vehiculos'` en `PeriodSearch.jsx`, `FilterCard.jsx` y `Vehicles.jsx`; `'/'` y `'/ayuda'` en `Navbar.jsx` y `Home.jsx`.
- **URLs del servidor:** las URLs firmadas (`request_url`, `submitUrl`, `resultsUrl`) y los enlaces de paginación (`vehicles.links[].url`) vienen en las props y se usan tal cual.
- No se usa Wayfinder.

## 7.3 Estado, contextos, hooks y estilos

| Aspecto | Implementación |
| --- | --- |
| Estado global | No hay Redux, Zustand ni Context propios. El estado compartido son las props de Inertia (`usePage().props`: `errors`, `flash`, `resultsUrl`). |
| Formularios | `useForm` de Inertia en `PeriodSearch`, `FilterCard`, `RequestRental`, `Auth/ConfirmPassword` y `Auth/VerifyEmail`. |
| Eventos del router | `router.on('start' / 'finish')` en `Vehicles.jsx` para el estado de carga. |
| Hooks personalizados | Ninguno. Solo `useState`, `useEffect`, `useRef` y `useReducer`. |
| Librería de UI | No hay librería de componentes (shadcn, MUI, etc.). Componentes propios con Tailwind. Iconos de `lucide-react`. `@headlessui/react` está instalado pero no se usa. |
| Estilos | Tailwind CSS 4 con `@import "tailwindcss"` y un `@theme` (fuente Figtree) en `resources/css/app.css`, procesado por `@tailwindcss/postcss` (`postcss.config.js`). `tailwind.config.js` (formato v3) no se carga porque `app.css` no tiene `@config` (ver [§15](technical-notes.md)). |
| Accesibilidad | `aria-invalid`, `aria-describedby`, `role="alert"`/`status`, `aria-current`, `sr-only`, foco gestionado tras errores, objetivos táctiles `min-h-11` y `prefers-reduced-motion` en `app.css`. |
| Formato | `formatClp()` (`CarCard.jsx`), `formatDay()` (`Vehicles.jsx`) y `Intl.DateTimeFormat('es-CL')`. `formatRutInput()` (`Components/formatRut.js`) formatea el RUT y mantiene la posición del cursor. |

## 7.4 Páginas

| Archivo en `resources/js/Pages` | Ruta que la renderiza | Props que recibe | Componentes principales |
| --- | --- | --- | --- |
| `Home.jsx` | `GET /` (`VehicleCatalogController@home`) | `filters`, `today`, `earliestPickup`, `businessTime` + `errors`, `flash` | `Navbar`, `FlashMessages`, `PeriodSearch` |
| `Vehicles.jsx` | `GET /vehiculos` (`VehicleCatalogController@index`) | `vehicles` (paginador: `data[]`, `links[]`, `total`, …), `filters`, `filterOptions` {`transmissions`, `categories`}, `today`, `earliestPickup`, `businessTime`, `hasSearched`, `fleet` (flota activa por categoría, solo sin fechas) + compartidas | `Navbar`, `FlashMessages`; sin fechas `FleetOverview`; con fechas `PeriodSearch` (formulario «Cambiar fechas»), `FilterCard`, `FleetCatalog` → `CarCard` |
| `RequestRental.jsx` | `GET /solicitud/{vehicle}` firmado (`VehicleCatalogController@requestRental`) | `id`, `vehicle`, `period`, `submitUrl`, `resultsUrl`, `days` + compartidas | `Navbar`, `FlashMessages`, `RentalForm`, `CustomerForm`, `VehicleSummary` |
| `Help.jsx` | `GET /ayuda` (`Route::inertia`) | Solo las compartidas | `Navbar` |
| `Auth/ConfirmPassword.jsx` | `GET /confirm-password` (`ConfirmablePasswordController@show`) | Compartidas | Formulario propio (`useForm`, `post(route('password.confirm'))`) |
| `Auth/VerifyEmail.jsx` | `GET /verify-email` (`EmailVerificationPromptController`) | `status` | Formulario propio (`post(route('verification.send'))`) |

Ficha de vehículo que envía el servidor (`VehicleCatalogController::serializeVehicle()`): `id`, `marca`, `modelo`, `tipo`, `categoria` (mismo valor que `tipo`), `anio`, `combustible`, `transmision`, `pasajeros`, `precio` (float), `maletas`, `imagen` (URL del disco `public` o `null`). En el catálogo se añade `request_url`. **No se envían** patente, color, kilometraje ni estado interno.

<a id="componentes"></a>
## 7.5 Componentes

| Componente | Props | Responsabilidad |
| --- | --- | --- |
| `Navbar.jsx` | — (lee `usePage()`) | Navegación Inicio / Vehículos / Ayuda con `aria-current`, menú móvil y enlace «Acceso del personal» a `/admin/login`. «Vehículos» abre siempre la flota sin fechas; los resultados con fechas y `/solicitud` marcan «Inicio» como sección activa. |
| `PeriodSearch.jsx` | `id`, `filters`, `today`, `earliestPickup`, `businessTime`, `initialErrors`, `onSearched`, `onCancel` | Fechas y horas de retiro y devolución. `timeOptionsFor()` replica los horarios de `RentalPeriod` (L-V 9–18, S 9–14, D 8–21, sin retiro el domingo, intervalos de 30 min) y bloquea las horas ya pasadas de hoy. Exporta `fieldClass` y `FieldError`. |
| `FilterCard.jsx` | `filters`, `options`, `initialErrors` | Filtros Tipo, Transmisión, Precio mín./máx. En escritorio es una barra; en móvil, un panel desplegable «Filtros». |
| `FleetCatalog.jsx` | `vehicles`, `isLoading` | Grilla de resultados, estados vacíos y paginación con `<Link>`. |
| `CarCard.jsx` | `requestUrl`, `marca`, `modelo`, `tipo`, `anio`, `combustible`, `transmision`, `pasajeros`, `maletas`, `precio`, `imagen` | Tarjeta con foto (`loading="lazy"`) y el botón «Solicitar arriendo». Exporta `formatClp`. |
| `VehicleSummary.jsx` | ficha + `dias`, `total` | Resumen lateral con el total estimado (`días × precio`). |
| `RentalForm.jsx` | `fechaInicio`, `fechaFin`, `horaInicio`, `horaFin` | Muestra el período elegido (solo lectura). |
| `CustomerForm.jsx` | `titulo`, `formData`, `handleChange`, `errors`, `required`, `includeAddress` | Campos `nombre`, `apellido`, `rut`, `correo`, `telefono` y `direccion` (opcional). |
| `FlashMessages.jsx` | — | Muestra `flash.success` (verde) y `flash.notice` (azul) con `role="status"`. |
| `formatRut.js` | `formatRutInput(value, cursor, previousValue, inputType)` | Formateo del RUT mientras se escribe. |

## 7.6 Build

- `vite.config.js`: `laravel({ input: 'resources/js/app.jsx', refresh: true })` y `react()`. No define alias. El `@/*` de `jsconfig.json` solo sirve para el editor y no se usa en imports.
- `npm run dev` levanta Vite con HMR (`@viteReactRefresh` en la vista raíz). `npm run build` genera `public/build/manifest.json`, cuyo hash es la versión de Inertia.
- Pruebas de frontend en [§14](testing-deployment.md).
