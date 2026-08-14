import { Search, MoreVertical } from "lucide-react";
import { useState } from "react";

import rentals from "../components/Rentals";
import ConfirmModal from "../components/ConfirmModal";


function RentalsSection() {

    const [search, setSearch] = useState("");
    const [openMenu, setOpenMenu] = useState(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [selectedRental, setSelectedRental] = useState(null);
    const [rentalList, setRentalList] = useState(rentals);

    const handleFinishClick = (rental) => {

        setSelectedRental(rental);
        setConfirmOpen(true);
        setOpenMenu(null);

    };

    const handleConfirmFinish = () => {

        setRentalList((actual) =>
            actual.map((rental) =>
                rental.id === selectedRental.id
                    ? {
                        ...rental,
                        estado: "Finalizada"
                    }
                    : rental
            )
        );

        setConfirmOpen(false);
        setSelectedRental(null);

    };
    // Filtrar reservas
    const filteredRentals = rentalList.filter((rental) => {

        const searchTerm = search.toLowerCase();

        return (
            `${rental.cliente.nombre} ${rental.cliente.apellido}`
                .toLowerCase()
                .includes(searchTerm) ||

            rental.cliente.correo
                .toLowerCase()
                .includes(searchTerm) ||

            rental.cliente.telefono
                .toLowerCase()
                .includes(searchTerm) ||

            rental.vehiculo.marca
                .toLowerCase()
                .includes(searchTerm) ||

            rental.vehiculo.modelo
                .toLowerCase()
                .includes(searchTerm) ||

            rental.vehiculo.patente
                .toLowerCase()
                .includes(searchTerm)
        );
    });


    const toggleMenu = (id) => {

        setOpenMenu(
            openMenu === id
                ? null
                : id
        );

    };


    return (
        <>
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
                        placeholder="Buscar por cliente, vehículo o patente..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full border rounded-lg py-2 pl-10 pr-4 focus:outline-none focus:ring-2 focus:ring-blue-500"
                    />

                </div>

            </div>


            {/* Tabla */}
            <div className="overflow-x-auto">

                <table className="min-w-full border border-gray-200 rounded-lg overflow-hidden">

                    <thead className="bg-gray-100">

                        <tr>

                            <th className="px-4 py-3 text-left font-semibold">
                                Cliente
                            </th>

                            <th className="px-4 py-3 text-left font-semibold">
                                Vehículo
                            </th>

                            <th className="px-4 py-3 text-left font-semibold">
                                Período
                            </th>

                            <th className="px-4 py-3 text-left font-semibold">
                                Precio Total
                            </th>

                            <th className="px-4 py-3 text-center font-semibold">
                                Estado
                            </th>

                            <th className="px-4 py-3 text-center font-semibold">
                                Acciones
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        {[...filteredRentals]
                        .sort((a, b) => {
                            if (a.estado === "Activa" && b.estado !== "Activa") {
                                return -1;
                            }

                            if (a.estado !== "Activa" && b.estado === "Activa") {
                                return 1;
                            }

                            return 0;
                        })
                        .map((rental) => (

                            <tr
                                key={rental.id}
                                className="border-t hover:bg-gray-50 transition"
                            >

                                {/* Cliente */}
                                <td className="px-4 py-4">

                                    <div>

                                        <p className="font-semibold text-gray-800">
                                            {rental.cliente.nombre}{" "}
                                            {rental.cliente.apellido}
                                        </p>

                                        <p className="text-sm text-gray-500">
                                            {rental.cliente.correo}
                                        </p>

                                        <p className="text-sm text-gray-500">
                                            {rental.cliente.telefono}
                                        </p>

                                    </div>

                                </td>


                                {/* Vehículo */}
                                <td className="px-4 py-4">

                                    <div>

                                        <p className="font-semibold text-gray-800">
                                            {rental.vehiculo.marca}{" "}
                                            {rental.vehiculo.modelo}
                                        </p>

                                        <p className="text-sm text-gray-500">
                                            Patente: {rental.vehiculo.patente}
                                        </p>

                                    </div>

                                </td>


                                {/* Período */}
                                <td className="px-4 py-4">

                                    <div>

                                        <p className="text-sm">

                                            <span className="font-medium">
                                                Inicio:
                                            </span>{" "}

                                            {rental.fechaInicio}

                                        </p>

                                        <p className="text-sm text-gray-500">

                                            <span className="font-medium">
                                                Fin:
                                            </span>{" "}

                                            {rental.fechaFin}

                                        </p>

                                    </div>

                                </td>
                                {/*Precio Total*/}
                                <td className="px-4 py-4">

                                    <p className="font-semibold text-gray-800">
                                        $ -
                                    </p>

                                </td>

                                {/* Estado */}
                                <td className="px-4 py-4 text-center">

                                    <span
                                        className={`inline-flex px-3 py-1 rounded-full text-sm font-semibold ${
                                            rental.estado === "Activa"
                                                ? "bg-green-100 text-green-700"
                                                : "bg-yellow-100 text-yellow-700"
                                        }`}
                                    >
                                        {rental.estado}
                                    </span>

                                </td>


                                {/* Acciones */}
                                <td className="px-4 py-4">

                                    <div className="relative flex justify-center">

                                        {rental.estado !== "Finalizada" && (
                                            <>
                                                <button
                                                    onClick={() => toggleMenu(rental.id)}
                                                    className="p-2 rounded-lg hover:bg-gray-100 transition"
                                                    title="Opciones"
                                                >
                                                    <MoreVertical size={20} />
                                                </button>

                                                {/* Menú */}
                                                {openMenu === rental.id && (
                                                    <div className="absolute right-0 top-10 w-44 bg-white border border-gray-200 rounded-lg shadow-lg z-20">

                                                        <button
                                                            className="w-full text-left px-4 py-2 hover:bg-gray-50 transition"
                                                            onClick={() => {
                                                                console.log("Ver detalles:", rental.id);
                                                                setOpenMenu(null);
                                                            }}
                                                        >
                                                            Ver detalles
                                                        </button>

                                                        <button
                                                            className="w-full text-left px-4 py-2 hover:bg-gray-50 transition"
                                                            onClick={() => {
                                                                console.log("Modificar:", rental.id);
                                                                setOpenMenu(null);
                                                            }}
                                                        >
                                                            Modificar
                                                        </button>

                                                        <button
                                                            className="w-full text-left px-4 py-2 text-red-600 hover:bg-red-50 transition"
                                                            onClick={() => handleFinishClick(rental)}
                                                        >
                                                            Finalizar
                                                        </button>

                                                    </div>
                                                )}

                                            </>
                                        )}

                                    </div>

                                </td>

                            </tr>

                        ))}

                    </tbody>

                </table>

            </div>


            {/* Sin resultados */}
            {filteredRentals.length === 0 && (

                <div className="flex flex-col items-center justify-center py-12 text-center">

                    <Search
                        size={42}
                        className="text-gray-300 mb-3"
                    />

                    <h3 className="text-lg font-semibold text-gray-700">
                        No se encontraron reservas
                    </h3>

                    <p className="text-gray-400 mt-1">
                        Intenta buscar con otro término.
                    </p>

                </div>

            )}

        </div>

        <ConfirmModal
            open={confirmOpen}
            title="¿Finalizar arriendo?"
            description={
                selectedRental
                    ? `¿Estás seguro de que deseas finalizar el arriendo de ${selectedRental.cliente.nombre} ${selectedRental.cliente.apellido}?`
                    : ""
            }
            confirmText="Finalizar"
            cancelText="Cancelar"
            onConfirm={handleConfirmFinish}
            onCancel={() => {
                setConfirmOpen(false);
                setSelectedRental(null);
            }}
        />
        </>
    );

    
}

export default RentalsSection;