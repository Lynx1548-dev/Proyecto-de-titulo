import { useState } from "react";
import { Check } from "lucide-react";

import VehicleImageUpload from "./VehicleImageUpload";
import VehicleBasicInfo from "./VehicleBasicInfo";
import VehicleSpecifications from "./VehicleSpecifications";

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

  const [image, setImage] = useState(null);


  const handleChange = (e) => {
    const { name, value } = e.target;

    setVehicle((prev) => ({
      ...prev,
      [name]: value,
    }));
  };


  const handleSubmit = (e) => {
    e.preventDefault();

    if (onSubmit) {
      onSubmit(vehicle, image);
    } else {
      console.log(vehicle);
      console.log(image);
    }
  };


  return (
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
  );
}

export default VehicleForm;