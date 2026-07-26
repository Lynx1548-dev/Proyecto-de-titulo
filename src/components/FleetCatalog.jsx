import CarCard from "./CarCard";
import vehicles from "./Vehicles";
function FleetCatalog() {

  return (
    <section className="mt-12">

      <h2 className="text-3xl font-bold mb-8">
        Vehículos disponibles
      </h2>

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">

        {vehicles.map((vehiculo) => (

        <CarCard
            id={vehiculo.id}
            key = {vehiculo.id}
            marca={vehiculo.marca}
            modelo={vehiculo.modelo}
            tipo={vehiculo.tipo}
            anio={vehiculo.anio}
            combustible={vehiculo.combustible}
            transmision={vehiculo.transmision}
            pasajeros={vehiculo.pasajeros}
            precio={vehiculo.precio}
            imagen={vehiculo.imagen}
        />

    ))}
      </div>

    </section>
  );
}

export default FleetCatalog;