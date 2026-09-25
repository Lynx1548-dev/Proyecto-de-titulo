import SectionsHeader from "../components/SectionsHeader";
import VehicleForm from "../components/VehicleForm";

function AddVehicle() {

  const handleCreateVehicle = (vehicle, image) => {

    // Aquí más adelante enviaremos los datos al backend (Laravel)
    console.log("Vehículo:", vehicle);
    console.log("Imagen:", image);

  };

  return (
    <div className="min-h-screen bg-gray-100 py-8 px-6">

      <div className="max-w-7xl mx-auto">

        <SectionsHeader
          title="Añadir Vehículo"
        />

        <VehicleForm
          mode="create"
          onSubmit={handleCreateVehicle}
        />

      </div>

    </div>
  );
}

export default AddVehicle;