import { useParams } from "react-router-dom";
import SectionsHeader from "../components/SectionsHeader";
import VehicleForm from "../components/VehicleForm";
import vehicles from "../components/Vehicles";

function EditVehicle() {

    const { id } = useParams();

    const vehicle = vehicles.find(
        (vehicle) => vehicle.id === Number(id)
    );

    const handleEditVehicle = (updatedVehicle, image) => {

        console.log("Vehículo actualizado:", updatedVehicle);
        console.log("Nueva imagen:", image);

    };

    if (!vehicle) {
        return (
            <div className="min-h-screen bg-gray-100 py-8 px-6">
                <div className="max-w-7xl mx-auto">
                    <h2 className="text-2xl font-bold text-gray-800">
                        Vehículo no encontrado
                    </h2>
                </div>
            </div>
        );
    }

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