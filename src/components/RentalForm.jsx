function RentalForm({

    fechaInicio,
    fechaFin,

    setFechaInicio,
    setFechaFin

}) {
  return (
    <div className="bg-white rounded-2xl shadow-lg p-6">

      <h2 className="text-2xl font-bold mb-6">
        Datos del arriendo
      </h2>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-5">

        {/* Fecha retiro */}
        <div>
            <label className="block font-medium mb-2">
                Fecha de retiro
            </label>

            <input
                type="date"

                value={fechaInicio}

                onChange={(e) => setFechaInicio(e.target.value)}

                className="..."
            />
        </div>

        {/* Fecha devolución */}
        <div>
            <label className="block font-medium mb-2">
                Fecha de devolución
            </label>

            <input
                type="date"

                value={fechaFin}

                onChange={(e) => setFechaFin(e.target.value)}

                className="..."
            />
        </div>

      </div>


    </div>
  );
}

export default RentalForm;