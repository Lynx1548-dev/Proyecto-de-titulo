import { Search, CarFront } from "lucide-react";
import { useState } from "react";
import { useNavigate } from "react-router-dom";

import vehicles from "../components/Vehicles";
import VehicleCard from "../components/VehicleCard";

function VehiclesSection() {

    const navigate = useNavigate();

    const [search, setSearch] = useState("");
    const [vehicleList, setVehicleList] = useState(vehicles);

    // Filtrar vehículos según búsqueda
    const filteredVehicles = vehicleList.filter((vehicle) => {

        const searchTerm = search.toLowerCase();

        return (
            vehicle.marca.toLowerCase().includes(searchTerm) ||
            vehicle.modelo.toLowerCase().includes(searchTerm) ||
            vehicle.tipo.toLowerCase().includes(searchTerm) ||
            vehicle.estado.toLowerCase().includes(searchTerm)
        );
    });

    // Cambiar estado del vehículo
    const handleChangeStatus = (id, nuevoEstado) => {

        setVehicleList((actual) =>
            actual.map((vehicle) =>
                vehicle.id === id
                    ? { ...vehicle, estado: nuevoEstado }
                    : vehicle
            )
        );
    };

    return (
        <div className="bg-white rounded-2xl shadow-md p-6">

            {/* Encabezado */}
            <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">

                {/* Buscador */}
                <div className="flex-1 relative max-w-md">

                    <Search
                        size={18}
                        className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
                    />

                    <input
                        type="text"
                        placeholder="Buscar por marca, modelo o estado..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full border rounded-lg py-2 pl-10 pr-4 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    />

                </div>

                {/* Agregar vehículo */}
                <button
                    className="flex items-center justify-center gap-2 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition"
                    onClick={() => navigate("/dashboard/agregar-vehiculo")}
                >
                    <CarFront size={20} />
                    Agregar vehículo
                </button>

            </div>

            {/* Contador */}
            <div className="mb-5">
                <p className="text-sm text-gray-500">
                    Mostrando{" "}
                    <span className="font-semibold text-gray-700">
                        {filteredVehicles.length}
                    </span>{" "}
                    vehículo{filteredVehicles.length !== 1 && "s"}
                </p>
            </div>

            {/* Cards */}
            {filteredVehicles.length > 0 ? (

                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">

                    {filteredVehicles.map((vehicle) => (

                        <VehicleCard
                            key={vehicle.id}
                            vehicle={vehicle}
                            onChangeStatus={handleChangeStatus}
                        />

                    ))}

                </div>

            ) : (

                /* Sin resultados */
                <div className="flex flex-col items-center justify-center py-16 text-center">

                    <Search
                        size={48}
                        className="text-gray-300 mb-4"
                    />

                    <h3 className="text-lg font-semibold text-gray-700">
                        No se encontraron vehículos
                    </h3>

                    <p className="text-gray-400 mt-1">
                        Intenta buscar con otro término.
                    </p>

                </div>

            )}

        </div>
    );
}

export default VehiclesSection;