import { useEffect, useMemo, useState } from "react";
import {
    Search,
    Plus,
    MoreVertical,
    CalendarDays,
    Car,
    X,
    Check,
    Trash2,
} from "lucide-react";

// ==========================================
// VEHÍCULOS MOCK
// ==========================================

const vehicles = [
    {
        id: 1,
        patente: "ABCD12",
        marca: "Toyota",
        modelo: "Corolla Cross",
        estado: "Disponible",
    },
    {
        id: 2,
        patente: "EFGH34",
        marca: "Kia",
        modelo: "Sportage",
        estado: "Arrendado",
    },
    {
        id: 3,
        patente: "IJKL56",
        marca: "Mazda",
        modelo: "CX-5",
        estado: "Disponible",
    },
    {
        id: 4,
        patente: "MNOP78",
        marca: "Hyundai",
        modelo: "Tucson",
        estado: "Fuera de servicio",
    },
    {
        id: 5,
        patente: "QRST90",
        marca: "Nissan",
        modelo: "Qashqai",
        estado: "Disponible",
    },
];

// ==========================================
// MANTENCIONES MOCK
// ==========================================

const initialMaintenances = [
    {
        id: 1,
        vehiculoId: 1,
        titulo: "Cambio de neumáticos",
        descripcion:
            "Revisar desgaste de los neumáticos y realizar cambio de ser necesario.",
        fechaProgramada: "2026-09-25",
        estado: "Programada",
    },
    {
        id: 2,
        vehiculoId: 2,
        titulo: "Cambio de aceite",
        descripcion:
            "Realizar cambio de aceite y revisar niveles generales del vehículo.",
        fechaProgramada: "2026-09-22",
        estado: "Programada",
    },
    {
        id: 3,
        vehiculoId: 3,
        titulo: "Revisión de frenos",
        descripcion:
            "Revisar pastillas, discos y sistema general de frenado.",
        fechaProgramada: "2026-09-15",
        estado: "Programada",
    },
    {
        id: 4,
        vehiculoId: 5,
        titulo: "Revisión técnica",
        descripcion:
            "Llevar vehículo a revisión técnica correspondiente.",
        fechaProgramada: "2026-10-05",
        estado: "Programada",
    },
];

// ==========================================
// COMPONENTE
// ==========================================

function MaintenanceSection() {
    const [maintenances, setMaintenances] = useState(initialMaintenances);
    const [search, setSearch] = useState("");

    const [showModal, setShowModal] = useState(false);
    const [openMenu, setOpenMenu] = useState(null);

    const [newMaintenance, setNewMaintenance] = useState({
        vehiculoId: "",
        titulo: "",
        descripcion: "",
        fechaProgramada: "",
    });

    // ==========================================
    // OBTENER VEHÍCULO
    // ==========================================

    const getVehicle = (vehicleId) => {
        return vehicles.find((vehicle) => vehicle.id === vehicleId);
    };

    // ==========================================
    // OBTENER ESTADO AUTOMÁTICO
    // ==========================================

    const getMaintenanceStatus = (maintenance) => {
        // Si fue marcada manualmente como realizada,
        // siempre mantiene ese estado.
        if (maintenance.estado === "Realizada") {
            return "Realizada";
        }

        const today = new Date();
        today.setHours(0, 0, 0, 0);

        const scheduledDate = new Date(
            `${maintenance.fechaProgramada}T00:00:00`
        );

        // Diferencia en días
        const differenceInTime =
            today.getTime() - scheduledDate.getTime();

        const differenceInDays = Math.floor(
            differenceInTime / (1000 * 60 * 60 * 24)
        );

        // Fecha futura
        if (differenceInDays < 0) {
            return "Programada";
        }

        // Fecha actual o máximo 7 días después
        if (differenceInDays <= 7) {
            return "Atención";
        }

        // Más de 7 días
        return "Atrasada";
    };

    // ==========================================
    // ACTUALIZAR ESTADOS
    // ==========================================

    useEffect(() => {
        setMaintenances((current) =>
            current.map((maintenance) => ({
                ...maintenance,
                estado:
                    maintenance.estado === "Realizada"
                        ? "Realizada"
                        : getMaintenanceStatus(maintenance),
            }))
        );
    }, []);

    // ==========================================
    // FILTRAR Y ORDENAR
    // ==========================================

    const filteredMaintenances = useMemo(() => {
        const searchTerm = search.toLowerCase().trim();

        const filtered = maintenances.filter((maintenance) => {
            const vehicle = getVehicle(maintenance.vehiculoId);

            if (!searchTerm) {
                return true;
            }

            return (
                maintenance.titulo
                    .toLowerCase()
                    .includes(searchTerm) ||
                maintenance.descripcion
                    .toLowerCase()
                    .includes(searchTerm) ||
                vehicle?.patente
                    .toLowerCase()
                    .includes(searchTerm) ||
                vehicle?.marca
                    .toLowerCase()
                    .includes(searchTerm) ||
                vehicle?.modelo
                    .toLowerCase()
                    .includes(searchTerm)
            );
        });

        // ==========================================
        // ORDEN DE PRIORIDAD
        // ==========================================

        const priority = {
            Atención: 1,
            Programada: 2,
            Atrasada: 3,
            Realizada: 4,
        };

        return filtered.sort((a, b) => {
            const statusA = getMaintenanceStatus(a);
            const statusB = getMaintenanceStatus(b);

            // Primero por estado
            if (priority[statusA] !== priority[statusB]) {
                return priority[statusA] - priority[statusB];
            }

            // Dentro del mismo estado, ordenar por fecha
            return (
                new Date(a.fechaProgramada) -
                new Date(b.fechaProgramada)
            );
        });
    }, [search, maintenances]);

    // ==========================================
    // ABRIR MODAL
    // ==========================================

    const openMaintenanceModal = () => {
        setNewMaintenance({
            vehiculoId: "",
            titulo: "",
            descripcion: "",
            fechaProgramada: "",
        });

        setShowModal(true);
    };

    // ==========================================
    // CERRAR MODAL
    // ==========================================

    const closeMaintenanceModal = () => {
        setShowModal(false);
    };

    // ==========================================
    // GUARDAR MANTENIMIENTO
    // ==========================================

    const saveMaintenance = () => {
        if (
            !newMaintenance.vehiculoId ||
            !newMaintenance.titulo.trim() ||
            !newMaintenance.descripcion.trim() ||
            !newMaintenance.fechaProgramada
        ) {
            alert("Completa todos los campos.");
            return;
        }

        const maintenance = {
            id: Date.now(),
            vehiculoId: Number(newMaintenance.vehiculoId),
            titulo: newMaintenance.titulo.trim(),
            descripcion: newMaintenance.descripcion.trim(),
            fechaProgramada: newMaintenance.fechaProgramada,
            estado: "Programada",
        };

        setMaintenances((current) => [
            ...current,
            maintenance,
        ]);

        closeMaintenanceModal();
    };

    // ==========================================
    // MARCAR COMO REALIZADA
    // ==========================================

    const markAsCompleted = (id) => {
        setMaintenances((current) =>
            current.map((maintenance) =>
                maintenance.id === id
                    ? {
                          ...maintenance,
                          estado: "Realizada",
                      }
                    : maintenance
            )
        );

        setOpenMenu(null);
    };

    // ==========================================
    // ELIMINAR
    // ==========================================

    const deleteMaintenance = (id) => {
        const confirmed = window.confirm(
            "¿Estás seguro de que deseas eliminar este mantenimiento?"
        );

        if (!confirmed) {
            return;
        }

        setMaintenances((current) =>
            current.filter(
                (maintenance) => maintenance.id !== id
            )
        );

        setOpenMenu(null);
    };

    // ==========================================
    // FORMATEAR FECHA
    // ==========================================

    const formatDate = (date) => {
        const [year, month, day] = date.split("-");

        return `${day}/${month}/${year}`;
    };

    // ==========================================
    // ESTILOS DEL ESTADO
    // ==========================================

    const getStatusStyles = (status) => {
        switch (status) {
            case "Atención":
                return "bg-red-100 text-red-700";

            case "Programada":
                return "bg-blue-100 text-blue-700";

            case "Atrasada":
                return "bg-gray-200 text-gray-600";

            case "Realizada":
                return "bg-green-100 text-green-700";

            default:
                return "bg-gray-100 text-gray-600";
        }
    };

    return (
        <div className="p-8">
            {/* ==========================================
                ENCABEZADO
            ========================================== */}

            <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
                <div>
                    <h1 className="text-3xl font-bold text-gray-900">
                        Notificaciones de mantenimiento
                    </h1>

                    <p className="text-gray-500 mt-2">
                        Gestiona los mantenimientos programados para
                        los vehículos.
                    </p>
                </div>

                <button
                    onClick={openMaintenanceModal}
                    className="flex items-center justify-center gap-2 bg-blue-600 text-white px-5 py-3 rounded-lg hover:bg-blue-700 transition"
                >
                    <Plus size={20} />

                    Agregar mantenimiento
                </button>
            </div>

            {/* ==========================================
                BUSCADOR
            ========================================== */}

            <div className="relative mb-6">
                <Search
                    size={20}
                    className="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"
                />

                <input
                    type="text"
                    value={search}
                    onChange={(e) =>
                        setSearch(e.target.value)
                    }
                    placeholder="Buscar por patente, marca, modelo o mantenimiento..."
                    className="w-full bg-white border border-gray-200 rounded-lg pl-12 pr-4 py-3 outline-none focus:ring-2 focus:ring-blue-500"
                />
            </div>

            {/* ==========================================
                LISTA
            ========================================== */}

            <div className="space-y-4">
                {filteredMaintenances.length === 0 ? (
                    <div className="bg-white border border-gray-200 rounded-xl p-10 text-center">
                        <Car
                            size={40}
                            className="mx-auto text-gray-300 mb-3"
                        />

                        <h3 className="text-lg font-semibold text-gray-700">
                            No se encontraron mantenimientos
                        </h3>

                        <p className="text-gray-500 mt-1">
                            Intenta modificar la búsqueda o agrega
                            un nuevo mantenimiento.
                        </p>
                    </div>
                ) : (
                    filteredMaintenances.map((maintenance) => {
                        const vehicle = getVehicle(
                            maintenance.vehiculoId
                        );

                        const status =
                            getMaintenanceStatus(maintenance);

                        return (
                            <div
                                key={maintenance.id}
                                className="bg-white border border-gray-200 rounded-xl p-5 shadow-sm"
                            >
                                <div className="flex flex-col lg:flex-row lg:items-center gap-5">
                                    {/* ==========================================
                                        VEHÍCULO
                                    ========================================== */}

                                    <div className="flex items-center gap-4 lg:w-[300px]">
                                        <div className="w-12 h-12 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                                            <Car
                                                size={24}
                                                className="text-gray-600"
                                            />
                                        </div>

                                        <div>
                                            <p className="font-semibold text-gray-900">
                                                {vehicle?.marca}{" "}
                                                {vehicle?.modelo}
                                            </p>

                                            <p className="text-sm text-gray-500 mt-1">
                                                Patente:{" "}
                                                <span className="font-medium text-gray-700">
                                                    {vehicle?.patente}
                                                </span>
                                            </p>
                                        </div>
                                    </div>

                                    {/* ==========================================
                                        INFORMACIÓN
                                    ========================================== */}

                                    <div className="flex-1">
                                        <div className="flex flex-wrap items-center gap-3 mb-2">
                                            <h3 className="text-lg font-semibold text-gray-900">
                                                {maintenance.titulo}
                                            </h3>

                                            <span
                                                className={`px-3 py-1 rounded-full text-xs font-semibold ${getStatusStyles(
                                                    status
                                                )}`}
                                            >
                                                {status}
                                            </span>
                                        </div>

                                        <p className="text-sm text-gray-500 line-clamp-2">
                                            {
                                                maintenance.descripcion
                                            }
                                        </p>

                                        <div className="flex items-center gap-2 text-sm text-gray-500 mt-3">
                                            <CalendarDays size={17} />

                                            <span>
                                                Fecha programada:{" "}
                                                <span className="font-medium text-gray-700">
                                                    {formatDate(
                                                        maintenance.fechaProgramada
                                                    )}
                                                </span>
                                            </span>
                                        </div>
                                    </div>

                                    {/* ==========================================
                                        MENÚ
                                    ========================================== */}

                                    <div className="relative self-start lg:self-center">
                                        <button
                                            onClick={() =>
                                                setOpenMenu(
                                                    openMenu ===
                                                        maintenance.id
                                                        ? null
                                                        : maintenance.id
                                                )
                                            }
                                            className="p-2 rounded-lg hover:bg-gray-100 transition"
                                        >
                                            <MoreVertical
                                                size={21}
                                                className="text-gray-600"
                                            />
                                        </button>

                                        {openMenu ===
                                            maintenance.id && (
                                            <div className="absolute right-0 top-11 z-20 w-52 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                                                {status !==
                                                    "Realizada" && (
                                                    <button
                                                        onClick={() =>
                                                            markAsCompleted(
                                                                maintenance.id
                                                            )
                                                        }
                                                        className="w-full flex items-center gap-3 px-4 py-3 text-sm text-gray-700 hover:bg-gray-50"
                                                    >
                                                        <Check
                                                            size={17}
                                                            className="text-green-600"
                                                        />

                                                        Marcar como
                                                        realizada
                                                    </button>
                                                )}

                                                <button
                                                    onClick={() =>
                                                        deleteMaintenance(
                                                            maintenance.id
                                                        )
                                                    }
                                                    className="w-full flex items-center gap-3 px-4 py-3 text-sm text-red-600 hover:bg-red-50"
                                                >
                                                    <Trash2
                                                        size={17}
                                                    />

                                                    Eliminar
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })
                )}
            </div>

            {/* ==========================================
                MODAL AGREGAR MANTENIMIENTO
            ========================================== */}

            {showModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <div className="bg-white w-full max-w-2xl rounded-xl shadow-xl">
                        {/* Header */}
                        <div className="flex items-center justify-between px-6 py-5 border-b border-gray-200">
                            <div>
                                <h2 className="text-xl font-bold text-gray-900">
                                    Agregar mantenimiento
                                </h2>

                                <p className="text-sm text-gray-500 mt-1">
                                    Programa un nuevo mantenimiento
                                    para un vehículo.
                                </p>
                            </div>

                            <button
                                onClick={closeMaintenanceModal}
                                className="p-2 rounded-lg hover:bg-gray-100 transition"
                            >
                                <X size={21} />
                            </button>
                        </div>

                        {/* Contenido */}
                        <div className="p-6 space-y-5">
                            {/* Vehículo */}
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">
                                    Vehículo
                                </label>

                                <select
                                    value={
                                        newMaintenance.vehiculoId
                                    }
                                    onChange={(e) =>
                                        setNewMaintenance({
                                            ...newMaintenance,
                                            vehiculoId:
                                                e.target.value,
                                        })
                                    }
                                    className="w-full border border-gray-300 rounded-lg px-4 py-3 outline-none focus:ring-2 focus:ring-blue-500"
                                >
                                    <option value="">
                                        Seleccionar vehículo
                                    </option>

                                    {vehicles.map((vehicle) => (
                                        <option
                                            key={vehicle.id}
                                            value={vehicle.id}
                                        >
                                            {vehicle.patente} —{" "}
                                            {vehicle.marca}{" "}
                                            {vehicle.modelo}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {/* Título */}
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">
                                    Título
                                </label>

                                <input
                                    type="text"
                                    value={newMaintenance.titulo}
                                    onChange={(e) =>
                                        setNewMaintenance({
                                            ...newMaintenance,
                                            titulo: e.target.value,
                                        })
                                    }
                                    placeholder="Ej: Cambio de neumáticos"
                                    className="w-full border border-gray-300 rounded-lg px-4 py-3 outline-none focus:ring-2 focus:ring-blue-500"
                                />
                            </div>

                            {/* Descripción */}
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">
                                    Descripción
                                </label>

                                <textarea
                                    value={
                                        newMaintenance.descripcion
                                    }
                                    onChange={(e) =>
                                        setNewMaintenance({
                                            ...newMaintenance,
                                            descripcion:
                                                e.target.value,
                                        })
                                    }
                                    placeholder="Describe brevemente el mantenimiento..."
                                    rows={4}
                                    className="w-full border border-gray-300 rounded-lg px-4 py-3 outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                                />
                            </div>

                            {/* Fecha */}
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">
                                    Fecha programada
                                </label>

                                <input
                                    type="date"
                                    value={
                                        newMaintenance.fechaProgramada
                                    }
                                    onChange={(e) =>
                                        setNewMaintenance({
                                            ...newMaintenance,
                                            fechaProgramada:
                                                e.target.value,
                                        })
                                    }
                                    className="w-full border border-gray-300 rounded-lg px-4 py-3 outline-none focus:ring-2 focus:ring-blue-500"
                                />
                            </div>
                        </div>

                        {/* Footer */}
                        <div className="flex justify-end gap-3 px-6 py-5 border-t border-gray-200">
                            <button
                                onClick={closeMaintenanceModal}
                                className="px-5 py-2.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 transition"
                            >
                                Cancelar
                            </button>

                            <button
                                onClick={saveMaintenance}
                                className="px-5 py-2.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition"
                            >
                                Guardar mantenimiento
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

export default MaintenanceSection;