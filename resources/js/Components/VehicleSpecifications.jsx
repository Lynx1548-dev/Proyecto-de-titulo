import ToggleButtonGroup from "./ToggleButtonGroup";

function VehicleSpecifications({ vehicle, setVehicle, onChange }) {
  return (
    <div className="bg-white rounded-2xl shadow-lg p-6">

      <h2 className="text-2xl font-bold mb-6">
        Especificaciones técnicas
      </h2>

      <div className="space-y-6">

        <ToggleButtonGroup
          label="Tipo de transmisión"
          options={["Automática", "Manual"]}
          value={vehicle.transmision}
          onChange={(transmision) =>
            setVehicle({
              ...vehicle,
              transmision,
            })
          }
        />

        <div>
          <label className="block font-medium mb-2">
            Tipo de combustible
          </label>

          <select
            name="combustible"
            value={vehicle.combustible}
            onChange={onChange}
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          >
            <option value="">Seleccione un combustible</option>
            <option value="Gasolina">Gasolina</option>
            <option value="Diésel">Diésel</option>
            <option value="Híbrido">Híbrido</option>
            <option value="Eléctrico">Eléctrico</option>
          </select>
        </div>

        <div>
          <label className="block font-medium mb-2">
            Capacidad de pasajeros
          </label>

          <input
            type="number"
            name="pasajeros"
            value={vehicle.pasajeros}
            onChange={onChange}
            min="1"
            max="20"
            placeholder="5"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            Precio diario
          </label>

          <input
            type="number"
            name="precio"
            value={vehicle.precio}
            onChange={onChange}
            min="0"
            placeholder="$45.000"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

      </div>

    </div>
  );
}

export default VehicleSpecifications;