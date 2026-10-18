import { Link } from "@inertiajs/react";
import CarCard from "./CarCard";

function FleetCatalog({ vehicles = { data: [], links: [], total: 0 } }) {
  const items = vehicles.data ?? [];
  const total = vehicles.total ?? items.length;

  return (
    <section className="mt-12">
      <h2 className="mb-8 text-3xl font-bold">Vehículos disponibles</h2>

      <p className="mb-6 text-gray-600" role="status">
        {total} {total === 1 ? "vehículo encontrado" : "vehículos encontrados"}
      </p>

      {total === 0 && (
        <div className="rounded-2xl bg-white p-8 text-center text-gray-600 shadow">
          No hay vehículos disponibles con estos filtros. Prueba con otras fechas o características.
        </div>
      )}

      {total > 0 && items.length === 0 && (
        <p className="rounded-2xl bg-white p-8 text-center text-gray-600 shadow">
          No hay vehículos en esta página.
        </p>
      )}

      <div className="grid grid-cols-1 gap-8 md:grid-cols-2 lg:grid-cols-3">
        {items.map((vehicle) => (
          <CarCard
            id={vehicle.id}
            requestUrl={vehicle.request_url}
            key={vehicle.id}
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
        ))}
      </div>

      {vehicles.last_page > 1 && (
        <nav aria-label="Páginas del catálogo" className="mt-8 flex flex-wrap justify-center gap-2">
          {vehicles.links.map((link) => {
            const label = link.label.includes("Previous")
              ? "Anterior"
              : link.label.includes("Next")
                ? "Siguiente"
                : link.label;
            const className = `rounded border px-3 py-2 text-sm ${link.active ? "bg-blue-600 text-white" : "bg-white text-blue-700"} ${link.url ? "hover:bg-blue-50" : "cursor-not-allowed opacity-50"}`;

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
