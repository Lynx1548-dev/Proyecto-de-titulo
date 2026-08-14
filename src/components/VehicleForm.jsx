import { useState } from "react";
import { Check } from "lucide-react";

import VehicleImageUpload from "./VehicleImageUpload";
import VehicleBasicInfo from "./VehicleBasicInfo";
import VehicleSpecifications from "./VehicleSpecifications";
import ConfirmModal from "./ConfirmModal";
import AlertModal from "./AlertModal";

function VehicleForm({
    mode = "create",
    initialData = {},
    onSubmit,
}) {

    const [vehicle, setVehicle] = useState({
        patente: "",
        categoria: "",
        marca: "",
        modelo: "",
        anio: "",
        transmision: "",
        combustible: "",
        pasajeros: "",
        precio: "",
        ...initialData,
    });

    const [image, setImage] = useState(
        initialData?.imagen || null
    );

    // Controla la aparición del modal
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [alertOpen, setAlertOpen] = useState(false);

    const handleChange = (e) => {

        const { name, value } = e.target;

        setVehicle((prev) => ({
            ...prev,
            [name]: value,
        }));

    };


    // Se ejecuta cuando presionamos "Guardar Cambios"
    const handleSubmit = (e) => {

        e.preventDefault();

        const camposVacios = Object.values(vehicle).some(
            (value) => String(value).trim() === ""
        );

        const imagenFaltante = !image;

        if (camposVacios || imagenFaltante) {
            setAlertOpen(true);
            return;
        }

        setConfirmOpen(true);
    };


    // Se ejecuta cuando el usuario confirma
    const handleConfirm = () => {

        setConfirmOpen(false);

        if (onSubmit) {
            onSubmit(vehicle, image);
        } else {
            console.log("Vehículo:", vehicle);
            console.log("Imagen:", image);
        }

    };


    // Se ejecuta cuando el usuario cancela
    const handleCancel = () => {

        setConfirmOpen(false);

    };


    return (
        <>
            <form
                onSubmit={handleSubmit}
                className="space-y-8"
            >

                <div className="grid grid-cols-1 lg:grid-cols-[340px_1fr] gap-8">

                    {/* Columna izquierda */}
                    <div>

                        <VehicleImageUpload
                            image={image}
                            setImage={setImage}
                        />

                    </div>


                    {/* Columna derecha */}
                    <div className="space-y-8">

                        <VehicleBasicInfo
                            vehicle={vehicle}
                            onChange={handleChange}
                        />


                        <VehicleSpecifications
                            vehicle={vehicle}
                            setVehicle={setVehicle}
                            onChange={handleChange}
                        />


                        <div className="flex justify-end">

                            <button
                                type="submit"
                                className="flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-lg transition"
                            >

                                <Check size={20} />

                                {mode === "create"
                                    ? "Añadir Vehículo"
                                    : "Guardar Cambios"}

                            </button>

                        </div>

                    </div>

                </div>

            </form>


            {/* Modal de confirmación */}
            <ConfirmModal
                open={confirmOpen}
                title={
                    mode === "create"
                        ? "¿Añadir vehículo?"
                        : "¿Guardar cambios?"
                }
                description={
                    mode === "create"
                        ? "¿Estás seguro de que deseas añadir este vehículo?"
                        : "¿Estás seguro de que deseas guardar los cambios realizados?"
                }
                confirmText={
                    mode === "create"
                        ? "Añadir"
                        : "Guardar"
                }
                cancelText="Cancelar"
                onConfirm={handleConfirm}
                onCancel={handleCancel}
            />

            <AlertModal
                open={alertOpen}
                title="Faltan campos"
                description="Debes completar todos los campos antes de guardar los cambios."
                buttonText="Aceptar"
                onClose={() => setAlertOpen(false)}
            />

        </>
    );
}

export default VehicleForm;