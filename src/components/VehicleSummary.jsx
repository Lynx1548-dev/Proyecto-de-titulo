import {
  Fuel,
  Users,
  Calendar,
  Settings2,
} from "lucide-react";


function VehicleSummary({
  marca,
  modelo,
  tipo,
  anio,
  combustible,
  transmision,
  pasajeros,
  precio,
  imagen,
  dias,
  total
}) {

  return (
    <div className="bg-white rounded-2xl shadow-lg overflow-hidden">

      {/* Imagen del vehículo */}
      <img
        src={imagen}
        alt={`${marca} ${modelo}`}
        className="w-full h-64 object-cover"
      />


      <div className="p-6">

        {/* Nombre */}
        <h2 className="text-3xl font-bold">
          {marca} {modelo}
        </h2>


        <p className="text-gray-500 mt-1">
          {tipo}
        </p>


        {/* Características */}
        <div className="mt-6 space-y-3">


          <div className="flex items-center gap-3">
            <Settings2
              size={20}
              className="text-blue-600"
            />

            <span>
              {transmision}
            </span>
          </div>



          <div className="flex items-center gap-3">
            <Fuel
              size={20}
              className="text-blue-600"
            />

            <span>
              {combustible}
            </span>
          </div>



          <div className="flex items-center gap-3">
            <Users
              size={20}
              className="text-blue-600"
            />

            <span>
              {pasajeros} pasajeros
            </span>
          </div>



          <div className="flex items-center gap-3">
            <Calendar
              size={20}
              className="text-blue-600"
            />

            <span>
              Año {anio}
            </span>
          </div>


        </div>


        {/* Precio */}
        <div className="mt-8 border-t pt-5">

          <p className="text-gray-500">
            Precio diario
          </p>

          <p className="text-3xl font-bold text-blue-600">
            ${precio.toLocaleString("es-CL")}
          </p>

        </div>

        <div className="mt-6 border-t pt-5">

            <div className="flex justify-between">
                <span>Días de arriendo</span>
                <span className="font-semibold">
                    {dias || 0}
                </span>
            </div>

        </div>

        <div className="mt-8 border-t pt-5">

          <p className="text-gray-500">
            Total Estimado
          </p>

          <p className="text-3xl font-bold text-blue-600">
            ${total.toLocaleString("es-CL")}
          </p>

        </div>


      </div>

    </div>
  );
}


export default VehicleSummary;