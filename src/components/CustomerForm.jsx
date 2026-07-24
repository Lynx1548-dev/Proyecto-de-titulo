function CustomerForm() {
  return (
    <div className="bg-white rounded-2xl shadow-lg p-6">

      <h2 className="text-2xl font-bold mb-6">
        Datos del cliente
      </h2>

      <div className="space-y-5">

        <div>
          <label className="block font-medium mb-2">
            Nombre
          </label>

          <input
            type="text"
            placeholder="Ingrese su nombre"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            Apellido
          </label>

          <input
            type="text"
            placeholder="Ingrese su apellido"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            RUT
          </label>

          <input
            type="text"
            placeholder="12.345.678-9"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            Correo electrónico
          </label>

          <input
            type="email"
            placeholder="correo@ejemplo.cl"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div>
          <label className="block font-medium mb-2">
            Teléfono
          </label>

          <input
            type="tel"
            placeholder="+56 9 1234 5678"
            className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

      </div>

    </div>
  );
}

export default CustomerForm;