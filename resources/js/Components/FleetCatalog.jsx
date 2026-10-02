import CarCard from "./CarCard";
function FleetCatalog({ vehicles = [] }) {

  return (
    <section className="mt-12">

      <h2 className="text-3xl font-bold mb-8">
        Vehículos disponibles
      </h2>

      <p className="mb-6 text-gray-600" role="status">
        {vehicles.length} {vehicles.length === 1 ? 'vehículo encontrado' : 'vehículos encontrados'}
      </p>
      {vehicles.length === 0 && (
        <div className="rounded-2xl bg-white p-8 text-center text-gray-600 shadow">
          No hay vehículos disponibles con estos filtros. Prueba con otras fechas o características.
        </div>
      )}

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">

        {vehicles.map((vehiculo) => (

        <CarCard
            id={vehiculo.id}
            requestUrl={vehiculo.request_url}
            key = {vehiculo.id}
            marca={vehiculo.marca}
            modelo={vehiculo.modelo}
            tipo={vehiculo.tipo}
            anio={vehiculo.anio}
            combustible={vehiculo.combustible}
            transmision={vehiculo.transmision}
            pasajeros={vehiculo.pasajeros}
            maletas={vehiculo.maletas}
            precio={vehiculo.precio}
            imagen={vehiculo.imagen}
        />

    ))}
      </div>

    </section>
  );
}

export default FleetCatalog;
