import {
  Fuel,
  Users,
  Luggage,
  Calendar,
  Settings2,
  ArrowRight,
} from "lucide-react";
import { Link } from "@inertiajs/react";

function CarCard({
    id,
    requestUrl,
    marca,
    modelo,
    tipo,
    anio,
    combustible,
    transmision,
    pasajeros,
    maletas,
    precio,
    imagen}) {
    
    

  return (
    <div className="bg-white rounded-2xl shadow-lg overflow-hidden hover:shadow-xl transition-shadow duration-300">

      {/* Imagen */}
      {imagen ? <img
        src= {imagen}
        alt={`${marca} ${modelo}`}
        className="w-full h-52 object-cover"
      /> : <div className="w-full h-52 bg-gray-100 flex items-center justify-center text-gray-600">Sin fotografía</div>}

      {/* Contenido */}
      <div className="p-6">

        <h3 className="text-xl font-bold">
          {marca} {modelo}
        </h3>

        <p className="text-gray-500 mb-6">
          {tipo}
        </p>

        {/* Características */}
        <div className="space-y-3 text-gray-700">

          <div className="flex items-center gap-3">
            <Settings2 size={18} className="text-blue-600" />
            <span>{transmision}</span>
          </div>

          <div className="flex items-center gap-3">
            <Fuel size={18} className="text-blue-600" />
            <span>{combustible}</span>
          </div>

          <div className="flex items-center gap-3">
            <Users size={18} className="text-blue-600" />
            <span>{pasajeros} pasajeros</span>
          </div>

          <div className="flex items-center gap-3">
            <Luggage size={18} className="text-blue-600" />
            <span>{maletas == null ? 'Maletas: sin especificar' : `${maletas} ${Number(maletas) === 1 ? 'maleta' : 'maletas'}`}</span>
          </div>

          <div className="flex items-center gap-3">
            <Calendar size={18} className="text-blue-600" />
            <span>{anio}</span>
          </div>

        </div>

        {/* Precio */}
        <div className="mt-6">

          <p className="text-sm text-gray-500">
            Precio
          </p>

          <p className="text-3xl font-bold text-blue-600">
            ${Number(precio).toLocaleString('es-CL')}
          </p>

          <p className="text-gray-500">
            por día
          </p>

        </div>

        {/* Botón */}
        <Link
        href={requestUrl}
        className="mt-6 w-full flex justify-center items-center gap-2 bg-blue-600 text-white py-3 rounded-lg hover:bg-blue-700 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">

          Solicitar arriendo

          <ArrowRight size={18} aria-hidden="true" />

        </Link>

      </div>

    </div>
  );
}

export default CarCard;
