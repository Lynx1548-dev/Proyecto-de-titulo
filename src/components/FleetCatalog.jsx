import CarCard from "./CarCard";

function FleetCatalog() {

const vehiculos = [
  {
    id: 1,
    marca: "Toyota",
    modelo: "Corolla Cross",
    tipo: "City Car",
    anio: 2024,
    combustible: "Gasolina",
    transmision: "Automático",
    pasajeros: 5,
    precio: 45000,
    imagen: "https://images.unsplash.com/photo-1550355291-bbee04a92027?w=800"
  },
  {
    id: 2,
    marca: "Kia",
    modelo: "Sportage",
    tipo: "SUV",
    anio: 2023,
    combustible: "Diésel",
    transmision: "Automático",
    pasajeros: 5,
    precio: 52000,
    imagen: "https://images.unsplash.com/photo-1503376780353-7e6692767b70?w=800"
  },
  {
    id: 3,
    marca: "Mazda",
    modelo: "CX-5",
    tipo: "SUV",
    anio: 2024,
    combustible: "Gasolina",
    transmision: "Automático",
    pasajeros: 5,
    precio: 60000,
    imagen: "https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?w=800"
  }
];
  return (
    <section className="mt-12">

      <h2 className="text-3xl font-bold mb-8">
        Vehículos disponibles
      </h2>

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">

        {vehiculos.map((vehiculo) => (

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