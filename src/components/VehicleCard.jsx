import { Pencil, Trash2 } from "lucide-react";
import {useNavigate} from "react-router-dom";
function VehicleCard({ vehicle, onChangeStatus }) {

    const estadoStyles = {
        Disponible: "bg-green-100 text-green-700",
        Arrendado: "bg-blue-100 text-blue-700",
        Reservado: "bg-purple-100 text-purple-700",
        "En mantención": "bg-yellow-100 text-yellow-700",
    };
    const navigate = useNavigate();
    return (
        <div className="bg-white rounded-2xl shadow-md overflow-hidden hover:shadow-lg transition">

            {/* Imagen */}
            <div className="relative">
                <img
                    src={vehicle.imagen}
                    alt={`${vehicle.marca} ${vehicle.modelo}`}
                    className="w-full h-48 object-cover"
                />

                {/* Estado */}
                <span
                    className={`absolute top-3 right-3 px-3 py-1 rounded-full text-sm font-semibold ${
                        estadoStyles[vehicle.estado] ||
                        "bg-gray-100 text-gray-700"
                    }`}
                >
                    {vehicle.estado}
                </span>
            </div>

            {/* Información */}
            <div className="p-5">

                {/* Nombre */}
                <div className="mb-4">
                    <h3 className="text-xl font-bold text-gray-800">
                        {vehicle.marca} {vehicle.modelo}
                    </h3>

                    <p className="text-sm text-gray-500">
                        {vehicle.tipo} · {vehicle.anio}
                    </p>
                </div>

                {/* Datos */}
                <div className="grid grid-cols-2 gap-3 text-sm mb-5">

                    <div>
                        <p className="text-gray-400">Combustible</p>
                        <p className="font-medium text-gray-700">
                            {vehicle.combustible}
                        </p>
                    </div>

                    <div>
                        <p className="text-gray-400">Transmisión</p>
                        <p className="font-medium text-gray-700">
                            {vehicle.transmision}
                        </p>
                    </div>

                    <div>
                        <p className="text-gray-400">Pasajeros</p>
                        <p className="font-medium text-gray-700">
                            {vehicle.pasajeros}
                        </p>
                    </div>

                    <div>
                        <p className="text-gray-400">Precio por día</p>
                        <p className="font-medium text-gray-700">
                            ${vehicle.precio.toLocaleString("es-CL")}
                        </p>
                    </div>

                </div>

                {/* Cambiar estado */}
                <div className="mb-5">
                    <label className="block text-sm font-medium text-gray-600 mb-2">
                        Estado del vehículo
                    </label>

                    <select
                        value={vehicle.estado}
                        onChange={(e) =>
                            onChangeStatus(vehicle.id, e.target.value)
                        }
                        className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                    >
                        <option value="Disponible">
                            Disponible
                        </option>
                        {/* 
                        <option value="Arrendado">
                            Arrendado
                        </option>

                        <option value="Reservado">
                            Reservado
                        </option>
                        */}
                        <option value="En mantención">
                            En mantención
                        </option>
                    </select>
                </div>

                {/* Acciones */}
                <div className="flex gap-2">

                    <button
                        className="flex-1 flex items-center justify-center gap-2 bg-blue-500 text-white py-2 rounded-lg hover:bg-blue-600 transition"
                        onClick={() => navigate(`/dashboard/editar-vehiculo/${vehicle.id}`)}
                    >
                        <Pencil size={18} />
                        Editar
                    </button>

                    <button
                        className="flex items-center justify-center bg-red-500 text-white px-4 rounded-lg hover:bg-red-600 transition"
                        title="Eliminar vehículo"
                    >
                        <Trash2 size={18} />
                    </button>

                </div>

            </div>
        </div>
    );
}

export default VehicleCard;