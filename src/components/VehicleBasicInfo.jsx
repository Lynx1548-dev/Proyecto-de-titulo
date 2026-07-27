function VehicleBasicInfo({ vehicle, onChange }) {
  return (
    <div className="bg-white rounded-2xl shadow-lg p-6">

      <h2 className="text-2xl font-bold mb-6">
        Información General
      </h2>

      <div className="space-y-5">

        <div>
          <label className="block font-medium mb-2">
            Patente
          </label>

          <input
            type="text"
            name="patente"
            value={vehicle.patente}
            onChange={onChange}
            placeholder="AA-BB-11"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            Categoría
          </label>

          <select
            name="categoria"
            value={vehicle.categoria}
            onChange={onChange}
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          >
            <option value="">Seleccione una categoría</option>
            <option value="Sedán">Sedán</option>
            <option value="SUV">SUV</option>
            <option value="Hatchback">Hatchback</option>
            <option value="Pickup">Pickup</option>
            <option value="Camioneta">Camioneta</option>
          </select>
        </div>

        <div>
          <label className="block font-medium mb-2">
            Marca
          </label>

          <input
            type="text"
            name="marca"
            value={vehicle.marca}
            onChange={onChange}
            placeholder="Toyota"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            Modelo
          </label>

          <input
            type="text"
            name="modelo"
            value={vehicle.modelo}
            onChange={onChange}
            placeholder="Corolla"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            Año
          </label>

          <input
            type="number"
            name="anio"
            value={vehicle.anio}
            onChange={onChange}
            placeholder="2025"
            min="1900"
            max="2100"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

      </div>

    </div>
  );
}

export default VehicleBasicInfo;