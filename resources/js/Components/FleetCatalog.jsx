import { Link } from "@inertiajs/react";
import CarCard from "./CarCard";

function FleetCatalog({ vehicles = { data: [], links: [], total: 0 }, isLoading = false }) {
  const items = vehicles.data ?? [];
  const total = vehicles.total ?? items.length;

  return (
    <section aria-labelledby="results-title" aria-busy={isLoading}>
      <div className="mb-4 flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="results-title" className="text-xl font-bold text-slate-900">Resultados</h2>
        <p className="text-slate-700" role="status">
          {isLoading ? "Actualizando resultados…" : `${total} ${total === 1 ? "vehículo encontrado" : "vehículos encontrados"}`}
        </p>
      </div>

      <div className={`transition-opacity ${isLoading ? "opacity-50" : ""}`}>
        {total === 0 && (
          <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center text-slate-700">
            <p className="font-semibold text-slate-900">No hay vehículos disponibles con esta búsqueda.</p>
            <p className="mt-1">Prueba con otras fechas u horas con «Cambiar fechas», o quita algunos filtros.</p>
          </div>
        )}

        {total > 0 && items.length === 0 && (
          <p className="rounded-2xl border border-slate-200 bg-white p-8 text-center text-slate-700">
            No hay vehículos en esta página.
          </p>
        )}

        <ul className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {items.map((vehicle) => (
            <li key={vehicle.id}>
              <CarCard
                requestUrl={vehicle.request_url}
                marca={vehicle.marca}
                modelo={vehicle.modelo}
                tipo={vehicle.tipo}
                anio={vehicle.anio}
                combustible={vehicle.combustible}
                transmision={vehicle.transmision}
                pasajeros={vehicle.pasajeros}
                maletas={vehicle.maletas}
                precio={vehicle.precio}
                imagen={vehicle.imagen}
              />
            </li>
          ))}
        </ul>
      </div>

      {vehicles.last_page > 1 && (
        <nav aria-label="Páginas de resultados" className="mt-8 flex flex-wrap justify-center gap-2">
          {vehicles.links.map((link) => {
            const label = link.label.includes("Previous")
              ? "Anterior"
              : link.label.includes("Next")
                ? "Siguiente"
                : link.label;
            const className = `inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border px-3 text-sm font-semibold ${link.active ? "border-blue-700 bg-blue-700 text-white" : "border-slate-400 bg-white text-blue-800"} ${link.url && !link.active ? "hover:bg-blue-50" : ""} ${link.url ? "" : "cursor-not-allowed text-slate-500"}`;

            return link.url ? (
              <Link
                href={link.url}
                key={link.label}
                aria-current={link.active ? "page" : undefined}
                className={className}
              >
                {label}
              </Link>
            ) : (
              <span key={link.label} aria-disabled="true" className={className}>
                {label}
              </span>
            );
          })}
        </nav>
      )}
    </section>
  );
}

export default FleetCatalog;
