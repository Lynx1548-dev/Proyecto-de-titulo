function FilterCard() {
  return (
    <section className="max-w-6xl mx-auto ">
      <div className="bg-white rounded-2xl shadow-xl p-8">

        <h2 className="text-2xl font-bold mb-6">
          Encuentra tu vehículo
        </h2>

        <div className="grid grid-cols-3 gap-6">

          <div>
            <label className="block mb-2 font-medium">
              Lugar de retiro
            </label>

            <select className="w-full border rounded-lg p-3">
              <option>Seleccionar</option>
            </select>
          </div>

          <div>
            <label className="block mb-2 font-medium">
              Fecha de retiro
            </label>

            <input
              type="date"
              className="w-full border rounded-lg p-3"
            />
          </div>

          <div>
            <label className="block mb-2 font-medium">
              Fecha de devolución
            </label>

            <input
              type="date"
              className="w-full border rounded-lg p-3"
            />
          </div>

          <div>
            <label className="block mb-2 font-medium">
              Transmisión
            </label>

            <select className="w-full border rounded-lg p-3">
              <option>Todas</option>
              <option>Automática</option>
              <option>Manual</option>
            </select>
          </div>

          <div>
            <label className="block mb-2 font-medium">
              Tipo
            </label>

            <select className="w-full border rounded-lg p-3">
              <option>Todos</option>
              <option>SUV</option>
              <option>Sedán</option>
              <option>Hatchback</option>
            </select>
          </div>

          <div className="flex items-end">
            <button className="w-full bg-blue-600 text-white rounded-lg p-3 hover:bg-blue-700 transition">
              Buscar vehículos
            </button>
          </div>

        </div>

      </div>
    </section>
  );
}

export default FilterCard;