import SectionsHeader from "../components/SectionsHeader";
import VehicleForm from "../components/VehicleForm";

function EditVehicle() {

  // Datos de ejemplo.
  // Más adelante se obtendrán desde Laravel mediante el ID del vehículo.
  const vehicle = {
    patente: "ABCD12",
    categoria: "SUV",
    marca: "Toyota",
    modelo: "RAV4",
    anio: "2024",
    transmision: "Automática",
    combustible: "Gasolina",
    pasajeros: "5",
    precio: "55000",
  };

  const handleEditVehicle = (updatedVehicle, image) => {

    console.log("Vehículo actualizado:", updatedVehicle);
    console.log("Nueva imagen:", image);

  };

  return (
    <div className="min-h-screen bg-gray-100 py-8 px-6">

      <div className="max-w-7xl mx-auto">

        <SectionsHeader
          title="Modificar Vehículo"
        />

        <VehicleForm
          mode="edit"
          initialData={vehicle}
          onSubmit={handleEditVehicle}
        />

      </div>

    </div>
  );
}

export default EditVehicle;