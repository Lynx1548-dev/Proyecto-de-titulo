import { Search, Check, X } from "lucide-react";
import { useState } from "react";

import rentalRequests from "../components/RentalRequests";
import ConfirmModal from "../components/ConfirmModal";

function RequestsSection() {

    const [search, setSearch] = useState("");
    const [requests, setRequests] = useState(rentalRequests);

    // Solicitud seleccionada para confirmar una acción
    const [selectedRequest, setSelectedRequest] = useState(null);

    // Acción que se quiere realizar
    const [selectedAction, setSelectedAction] = useState(null);

    // Mostrar / ocultar modal
    const [confirmOpen, setConfirmOpen] = useState(false);


    // Filtrar solicitudes
    const filteredRequests = requests.filter((request) => {

        const searchTerm = search.toLowerCase();

        return (
            request.cliente.nombre.toLowerCase().includes(searchTerm) ||
            request.cliente.correo.toLowerCase().includes(searchTerm) ||
            request.cliente.telefono.toLowerCase().includes(searchTerm) ||
            request.vehiculo.marca.toLowerCase().includes(searchTerm) ||
            request.vehiculo.modelo.toLowerCase().includes(searchTerm) ||
            request.vehiculo.patente.toLowerCase().includes(searchTerm)
        );
    });


    // Abrir modal para aceptar
    const handleAccept = (request) => {
        setSelectedRequest(request);
        setSelectedAction("Aceptado");
        setConfirmOpen(true);
    };


    // Abrir modal para rechazar
    const handleReject = (request) => {
        setSelectedRequest(request);
        setSelectedAction("Rechazado");
        setConfirmOpen(true);
    };


    // Cambiar estado de la solicitud
    const handleStatusChange = (id, nuevoEstado) => {

        setRequests((actual) =>
            actual.map((request) =>
                request.id === id
                    ? { ...request, estado: nuevoEstado }
                    : request
            )
        );
    };


    // Confirmar acción
    const handleConfirm = () => {

        if (!selectedRequest || !selectedAction) {
            return;
        }

        handleStatusChange(
            selectedRequest.id,
            selectedAction
        );

        // Cerrar modal
        setConfirmOpen(false);

        // Limpiar selección
        setSelectedRequest(null);
        setSelectedAction(null);
    };


    // Cancelar acción
    const handleCancel = () => {

        setConfirmOpen(false);
        setSelectedRequest(null);
        setSelectedAction(null);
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

                            <th className="px-4 py-3 text-center font-semibold">
                                Estado
                            </th>

                            <th className="px-4 py-3 text-center font-semibold">
                                Acciones
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        {filteredRequests.map((request) => (

                            <tr
                                key={request.id}
                                className="border-t hover:bg-gray-50 transition"
                            >

                                {/* Cliente */}
                                <td className="px-4 py-4">

                                    <div>

                                        <p className="font-semibold text-gray-800">
                                            {request.cliente.nombre}
                                        </p>

                                        <p className="text-sm text-gray-500">
                                            {request.cliente.correo}
                                        </p>

                                        <p className="text-sm text-gray-500">
                                            {request.cliente.telefono}
                                        </p>

                                    </div>

                                </td>


                                {/* Vehículo */}
                                <td className="px-4 py-4">

                                    <div>

                                        <p className="font-semibold text-gray-800">
                                            {request.vehiculo.marca}{" "}
                                            {request.vehiculo.modelo}
                                        </p>

                                        <p className="text-sm text-gray-500">
                                            Patente: {request.vehiculo.patente}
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
                                            {request.fechaInicio}
                                        </p>

                                        <p className="text-sm text-gray-500">
                                            <span className="font-medium">
                                                Fin:
                                            </span>{" "}
                                            {request.fechaFin}
                                        </p>

                                    </div>

                                </td>


                                {/* Estado */}
                                <td className="px-4 py-4 text-center">

                                    <span
                                        className={`inline-flex px-3 py-1 rounded-full text-sm font-semibold ${
                                            request.estado === "Pendiente"
                                                ? "bg-blue-100 text-blue-700"
                                                : request.estado === "Aceptado"
                                                ? "bg-green-100 text-green-700"
                                                : "bg-red-100 text-red-700"
                                        }`}
                                    >
                                        {request.estado}
                                    </span>

                                </td>


                                {/* Acciones */}
                                <td className="px-4 py-4">

                                    <div className="flex justify-center gap-2">

                                        {/* Aceptar */}
                                        <button
                                            className="p-2 rounded-lg bg-green-500 text-white hover:bg-green-600 transition disabled:opacity-40 disabled:cursor-not-allowed"
                                            title="Aceptar solicitud"
                                            disabled={request.estado !== "Pendiente"}
                                            onClick={() =>
                                                handleAccept(request)
                                            }
                                        >
                                            <Check size={18} />
                                        </button>


                                        {/* Rechazar */}
                                        <button
                                            className="p-2 rounded-lg bg-red-500 text-white hover:bg-red-600 transition disabled:opacity-40 disabled:cursor-not-allowed"
                                            title="Rechazar solicitud"
                                            disabled={request.estado !== "Pendiente"}
                                            onClick={() =>
                                                handleReject(request)
                                            }
                                        >
                                            <X size={18} />
                                        </button>

                                    </div>

                                </td>

                            </tr>

                        ))}

                    </tbody>

                </table>

            </div>


            {/* Sin resultados */}
            {filteredRequests.length === 0 && (

                <div className="flex flex-col items-center justify-center py-12 text-center">

                    <Search
                        size={42}
                        className="text-gray-300 mb-3"
                    />

                    <h3 className="text-lg font-semibold text-gray-700">
                        No se encontraron solicitudes
                    </h3>

                    <p className="text-gray-400 mt-1">
                        Intenta buscar con otro término.
                    </p>

                </div>

            )}


            {/* Modal de confirmación */}
            <ConfirmModal
                open={confirmOpen}

                title={
                    selectedAction === "Aceptado"
                        ? "Aceptar solicitud"
                        : "Rechazar solicitud"
                }

                description={
                    selectedRequest
                        ? `¿Está seguro de que desea ${
                            selectedAction === "Aceptado"
                                ? "aceptar"
                                : "rechazar"
                          } la solicitud de ${selectedRequest.cliente.nombre}?`
                        : ""
                }

                confirmText={
                    selectedAction === "Aceptado"
                        ? "Aceptar"
                        : "Rechazar"
                }

                cancelText="Cancelar"

                onCancel={handleCancel}

                onConfirm={handleConfirm}
            />

        </div>
    );
}

export default RequestsSection;