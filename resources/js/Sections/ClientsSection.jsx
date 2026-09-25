
import { useState } from "react";

import { Eye, X, Search, Plus } from "lucide-react";

import clients from "../Components/Clients";

function ClientsSection() {

    const [clientList, setClientList] = useState(clients);
    const [search, setSearch] = useState("");

    const [selectedClient, setSelectedClient] = useState(null);
    const [selectedObservation, setSelectedObservation] = useState(null);

    const [showObservationModal, setShowObservationModal] = useState(false);

    const [newObservation, setNewObservation] = useState({
        titulo: "",
        descripcion: "",
    });


    // =========================
    // FILTRO DE CLIENTES
    // =========================

    const filteredClients = clientList.filter((client) =>
        `${client.nombre} ${client.apellido} ${client.rut} ${client.correo} ${client.telefono}`
            .toLowerCase()
            .includes(search.toLowerCase())
    );


    // =========================
    // ABRIR OBSERVACIONES
    // =========================

    const openObservations = (client) => {

        setSelectedClient(client);

        if (client.observaciones && client.observaciones.length > 0) {
            setSelectedObservation(client.observaciones[0]);
        } else {
            setSelectedObservation(null);
        }
    };


    // =========================
    // CERRAR PANEL
    // =========================

    const closeObservations = () => {

        setSelectedClient(null);
        setSelectedObservation(null);
    };


    // =========================
    // ABRIR MODAL
    // =========================

    const openObservationModal = () => {

        setNewObservation({
            titulo: "",
            descripcion: "",
        });

        setShowObservationModal(true);
    };


    // =========================
    // CERRAR MODAL
    // =========================

    const closeObservationModal = () => {

        setShowObservationModal(false);

        setNewObservation({
            titulo: "",
            descripcion: "",
        });
    };


    // =========================
    // GUARDAR OBSERVACIÓN
    // =========================

    const saveObservation = () => {

        if (
            !newObservation.titulo.trim() ||
            !newObservation.descripcion.trim()
        ) {
            return;
        }

        const observation = {
            id: Date.now(),

            titulo: newObservation.titulo.trim(),

            descripcion: newObservation.descripcion.trim(),

            // Fecha generada automáticamente
            fecha: new Date().toLocaleDateString("es-CL"),
        };


        const updatedClient = {
            ...selectedClient,

            observaciones: [
                ...(selectedClient.observaciones || []),
                observation,
            ],
        };


        // Actualizar lista de clientes
        setClientList((currentClients) =>
            currentClients.map((client) =>
                client.id === selectedClient.id
                    ? updatedClient
                    : client
            )
        );


        // Mantener abierto el panel
        setSelectedClient(updatedClient);

        // Seleccionar nueva observación
        setSelectedObservation(observation);

        // Cerrar modal
        closeObservationModal();
    };


    return (
        <div className="relative">

            {/* =====================================================
                CONTENIDO PRINCIPAL
            ====================================================== */}

            <div className="bg-white rounded-2xl shadow-md p-6">

                {/* BUSCADOR */}

                <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">

                    <div className="flex-1 relative max-w-md">

                        <Search
                            size={18}
                            className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
                        />

                        <input
                            type="text"
                            placeholder="Buscar por nombre, RUT, correo o teléfono..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="
                                w-full
                                border
                                border-gray-300
                                rounded-lg
                                py-2
                                pl-10
                                pr-4
                                focus:outline-none
                                focus:ring-2
                                focus:ring-blue-500
                            "
                        />

                    </div>

                </div>


                {/* =================================================
                    TABLA DE CLIENTES
                ================================================== */}

                <div className="overflow-x-auto">

                    <table className="min-w-full border border-gray-200 rounded-lg overflow-hidden">

                        <thead className="bg-gray-100">

                            <tr>

                                <th className="px-4 py-3 text-left font-semibold">
                                    Nombre
                                </th>

                                <th className="px-4 py-3 text-left font-semibold">
                                    Apellido
                                </th>

                                <th className="px-4 py-3 text-left font-semibold">
                                    RUT
                                </th>

                                <th className="px-4 py-3 text-left font-semibold">
                                    Teléfono
                                </th>

                                <th className="px-4 py-3 text-left font-semibold">
                                    Correo electrónico
                                </th>

                                <th className="px-4 py-3 text-center font-semibold">
                                    Observaciones
                                </th>

                            </tr>

                        </thead>


                        <tbody>

                            {filteredClients.length > 0 ? (

                                filteredClients.map((client) => (

                                    <tr
                                        key={client.id}
                                        className="
                                            border-t
                                            hover:bg-gray-50
                                            transition
                                        "
                                    >

                                        <td className="px-4 py-3">
                                            {client.nombre}
                                        </td>

                                        <td className="px-4 py-3">
                                            {client.apellido}
                                        </td>

                                        <td className="px-4 py-3">
                                            {client.rut}
                                        </td>

                                        <td className="px-4 py-3">
                                            {client.telefono}
                                        </td>

                                        <td className="px-4 py-3">
                                            {client.correo}
                                        </td>

                                        <td className="px-4 py-3">

                                            <div className="flex justify-center">

                                                <button
                                                    onClick={() =>
                                                        openObservations(client)
                                                    }
                                                    className="
                                                        p-2
                                                        rounded-lg
                                                        bg-blue-500
                                                        text-white
                                                        hover:bg-blue-600
                                                        transition
                                                    "
                                                    title="Ver observaciones"
                                                >

                                                    <Eye size={18} />

                                                </button>

                                            </div>

                                        </td>

                                    </tr>

                                ))

                            ) : (

                                <tr>

                                    <td
                                        colSpan="6"
                                        className="
                                            px-4
                                            py-8
                                            text-center
                                            text-gray-500
                                        "
                                    >
                                        No se encontraron clientes.
                                    </td>

                                </tr>

                            )}

                        </tbody>

                    </table>

                </div>

            </div>


            {/* =====================================================
                PANEL LATERAL DE OBSERVACIONES
            ====================================================== */}

            {selectedClient && (

                <div className="fixed inset-0 z-50 flex">

                    {/* FONDO */}

                    <div
                        className="
                            absolute
                            inset-0
                            bg-black/30
                        "
                        onClick={closeObservations}
                    />


                    {/* PANEL */}

                    <div
                        className="
                            relative
                            ml-auto
                            w-full
                            max-w-md
                            h-full
                            bg-white
                            shadow-2xl
                            flex
                            flex-col
                        "
                    >

                        {/* =================================================
                            HEADER
                        ================================================== */}

                        <div
                            className="
                                flex
                                items-center
                                justify-between
                                px-6
                                py-5
                                border-b
                                shrink-0
                            "
                        >

                            <div>

                                <h2 className="text-xl font-bold text-gray-900">
                                    Observaciones
                                </h2>

                                <p className="text-sm text-gray-500 mt-1">
                                    {selectedClient.nombre}{" "}
                                    {selectedClient.apellido}
                                </p>

                            </div>


                            <div className="flex items-center gap-2">

                                {/* BOTÓN AGREGAR */}

                                <button
                                    onClick={openObservationModal}
                                    className="
                                        w-9
                                        h-9
                                        flex
                                        items-center
                                        justify-center
                                        rounded-lg
                                        bg-blue-600
                                        text-white
                                        hover:bg-blue-700
                                        transition
                                    "
                                    title="Agregar observación"
                                >

                                    <Plus size={20} />

                                </button>


                                {/* BOTÓN CERRAR */}

                                <button
                                    onClick={closeObservations}
                                    className="
                                        w-9
                                        h-9
                                        flex
                                        items-center
                                        justify-center
                                        rounded-lg
                                        bg-gray-100
                                        text-gray-600
                                        hover:bg-gray-200
                                        transition
                                    "
                                    title="Cerrar"
                                >

                                    <X size={20} />

                                </button>

                            </div>

                        </div>


                        {/* =================================================
                            LISTA DE OBSERVACIONES
                            
                            SOLO ESTA PARTE TIENE SCROLL
                        ================================================== */}

                        <div
                            className="
                                flex-1
                                overflow-y-auto
                                p-6
                                min-h-0
                            "
                        >

                            {selectedClient.observaciones &&
                            selectedClient.observaciones.length > 0 ? (

                                <div>

                                    <h3
                                        className="
                                            text-sm
                                            font-semibold
                                            text-gray-700
                                            mb-3
                                        "
                                    >
                                        Lista de observaciones
                                    </h3>


                                    <div className="space-y-2">

                                        {selectedClient.observaciones.map(
                                            (observation) => (

                                                <button
                                                    key={observation.id}
                                                    onClick={() =>
                                                        setSelectedObservation(
                                                            observation
                                                        )
                                                    }
                                                    className={`
                                                        w-full
                                                        text-left
                                                        p-3
                                                        rounded-lg
                                                        border
                                                        transition

                                                        ${
                                                            selectedObservation?.id ===
                                                            observation.id
                                                                ? "border-blue-500 bg-blue-50"
                                                                : "border-gray-200 hover:bg-gray-50"
                                                        }
                                                    `}
                                                >

                                                    <p className="font-medium text-gray-900">
                                                        {observation.titulo}
                                                    </p>

                                                    <p className="text-xs text-gray-500 mt-1">
                                                        Emitida el{" "}
                                                        {observation.fecha}
                                                    </p>

                                                </button>

                                            )
                                        )}

                                    </div>

                                </div>

                            ) : (

                                <div
                                    className="
                                        text-center
                                        py-10
                                        text-gray-500
                                    "
                                >

                                    <p>
                                        Este cliente no tiene observaciones
                                        registradas.
                                    </p>

                                    <p className="text-sm mt-2">
                                        Presiona el botón + para agregar una.
                                    </p>

                                </div>

                            )}

                        </div>


                        {/* =================================================
                            DETALLE DE OBSERVACIÓN
                            
                            SIEMPRE VISIBLE ABAJO
                        ================================================== */}

                        {selectedObservation && (

                            <div
                                className="
                                    shrink-0
                                    border-t
                                    border-gray-200
                                    bg-gray-50
                                    p-6
                                "
                            >

                                <h3 className="text-lg font-bold text-gray-900">

                                    {selectedObservation.titulo}

                                </h3>


                                <p className="text-xs text-gray-500 mt-1">

                                    Emitida el{" "}
                                    {selectedObservation.fecha}

                                </p>


                                {/* DESCRIPCIÓN */}

                                <div
                                    className="
                                        mt-4
                                        max-h-40
                                        overflow-y-auto
                                        pr-2
                                    "
                                >

                                    <p
                                        className="
                                            text-gray-600
                                            leading-relaxed
                                            whitespace-pre-line
                                        "
                                    >
                                        {selectedObservation.descripcion}
                                    </p>

                                </div>

                            </div>

                        )}

                    </div>

                </div>

            )}


            {/* =====================================================
                MODAL NUEVA OBSERVACIÓN
            ====================================================== */}

            {showObservationModal && (

                <div
                    className="
                        fixed
                        inset-0
                        z-[60]
                        flex
                        items-center
                        justify-center
                        bg-black/40
                        p-4
                    "
                >

                    <div
                        className="
                            w-full
                            max-w-lg
                            bg-white
                            rounded-2xl
                            shadow-2xl
                            p-6
                        "
                    >

                        {/* HEADER MODAL */}

                        <div
                            className="
                                flex
                                items-center
                                justify-between
                                mb-6
                            "
                        >

                            <div>

                                <h2 className="text-xl font-bold text-gray-900">
                                    Nueva observación
                                </h2>

                                <p className="text-sm text-gray-500 mt-1">
                                    {selectedClient.nombre}{" "}
                                    {selectedClient.apellido}
                                </p>

                            </div>


                            <button
                                onClick={closeObservationModal}
                                className="
                                    w-9
                                    h-9
                                    flex
                                    items-center
                                    justify-center
                                    rounded-lg
                                    bg-gray-100
                                    text-gray-600
                                    hover:bg-gray-200
                                    transition
                                "
                                title="Cerrar"
                            >

                                <X size={20} />

                            </button>

                        </div>


                        {/* FORMULARIO */}

                        <div className="space-y-5">

                            {/* TÍTULO */}

                            <div>

                                <label
                                    className="
                                        block
                                        text-sm
                                        font-medium
                                        text-gray-700
                                        mb-2
                                    "
                                >
                                    Título
                                </label>

                                <input
                                    type="text"
                                    value={newObservation.titulo}
                                    onChange={(e) =>
                                        setNewObservation({
                                            ...newObservation,
                                            titulo: e.target.value,
                                        })
                                    }
                                    placeholder="Ingrese el título de la observación"
                                    className="
                                        w-full
                                        border
                                        border-gray-300
                                        rounded-lg
                                        px-4
                                        py-2
                                        focus:outline-none
                                        focus:ring-2
                                        focus:ring-blue-500
                                    "
                                />

                            </div>


                            {/* DESCRIPCIÓN */}

                            <div>

                                <label
                                    className="
                                        block
                                        text-sm
                                        font-medium
                                        text-gray-700
                                        mb-2
                                    "
                                >
                                    Descripción
                                </label>

                                <textarea
                                    value={newObservation.descripcion}
                                    onChange={(e) =>
                                        setNewObservation({
                                            ...newObservation,
                                            descripcion: e.target.value,
                                        })
                                    }
                                    placeholder="Ingrese la descripción de la observación"
                                    rows={5}
                                    className="
                                        w-full
                                        border
                                        border-gray-300
                                        rounded-lg
                                        px-4
                                        py-2
                                        resize-none
                                        focus:outline-none
                                        focus:ring-2
                                        focus:ring-blue-500
                                    "
                                />

                            </div>

                        </div>


                        {/* BOTONES */}

                        <div
                            className="
                                flex
                                justify-end
                                gap-3
                                mt-6
                            "
                        >

                            <button
                                onClick={closeObservationModal}
                                className="
                                    px-4
                                    py-2
                                    rounded-lg
                                    border
                                    border-gray-300
                                    text-gray-700
                                    hover:bg-gray-100
                                    transition
                                "
                            >
                                Cancelar
                            </button>


                            <button
                                onClick={saveObservation}
                                disabled={
                                    !newObservation.titulo.trim() ||
                                    !newObservation.descripcion.trim()
                                }
                                className="
                                    px-4
                                    py-2
                                    rounded-lg
                                    bg-blue-600
                                    text-white
                                    hover:bg-blue-700
                                    transition
                                    disabled:opacity-50
                                    disabled:cursor-not-allowed
                                "
                            >
                                Guardar
                            </button>

                        </div>

                    </div>

                </div>

            )}

        </div>
    );
}

export default ClientsSection;