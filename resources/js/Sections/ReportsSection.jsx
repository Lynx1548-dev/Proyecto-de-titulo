import { useState } from "react";
import {
    BarChart,
    Bar,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    ResponsiveContainer,
    PieChart,
    Pie,
    Cell,
    Legend,
} from "recharts";


// ============================================================
// DATOS MOCK
// Posteriormente estos datos vendrán desde Laravel
// ============================================================

const monthlyReports = {

    "2026-09": {

        // Vehículos más arrendados
        vehicles: [
            {
                marca: "Toyota",
                modelo: "Corolla Cross",
                arriendos: 18,
            },
            {
                marca: "Kia",
                modelo: "Sportage",
                arriendos: 15,
            },
            {
                marca: "Mazda",
                modelo: "CX-5",
                arriendos: 12,
            },
            {
                marca: "Hyundai",
                modelo: "Tucson",
                arriendos: 10,
            },
            {
                marca: "Suzuki",
                modelo: "Swift",
                arriendos: 9,
            },
            {
                marca: "Nissan",
                modelo: "Qashqai",
                arriendos: 8,
            },
            {
                marca: "Chevrolet",
                modelo: "Tracker",
                arriendos: 7,
            },
            {
                marca: "Volkswagen",
                modelo: "T-Cross",
                arriendos: 6,
            },
            {
                marca: "MG",
                modelo: "ZS",
                arriendos: 5,
            },
            {
                marca: "Peugeot",
                modelo: "2008",
                arriendos: 4,
            },
        ],

        // Categorías de vehículos
        categories: [
            {
                categoria: "SUV",
                frecuencia: 35,
            },
            {
                categoria: "Sedán",
                frecuencia: 24,
            },
            {
                categoria: "Hatchback",
                frecuencia: 18,
            },
            {
                categoria: "Pickup",
                frecuencia: 12,
            },
            {
                categoria: "Crossover",
                frecuencia: 10,
            },
            {
                categoria: "Familiar",
                frecuencia: 8,
            },
            {
                categoria: "Compacto",
                frecuencia: 7,
            },
            {
                categoria: "Van",
                frecuencia: 5,
            },
            {
                categoria: "Premium",
                frecuencia: 4,
            },
            {
                categoria: "Todoterreno",
                frecuencia: 3,
            },
        ],

        // Clientes más frecuentes
        clients: [
            {
                nombre: "Juan",
                apellido: "Pérez",
                rut: "12.345.678-9",
                arriendos: 8,
            },
            {
                nombre: "María",
                apellido: "González",
                rut: "18.456.789-2",
                arriendos: 7,
            },
            {
                nombre: "Pedro",
                apellido: "Soto",
                rut: "15.234.567-8",
                arriendos: 6,
            },
            {
                nombre: "Camila",
                apellido: "Rojas",
                rut: "19.345.678-1",
                arriendos: 6,
            },
            {
                nombre: "Andrés",
                apellido: "Muñoz",
                rut: "14.567.890-3",
                arriendos: 5,
            },
            {
                nombre: "Daniela",
                apellido: "Contreras",
                rut: "17.234.567-5",
                arriendos: 5,
            },
            {
                nombre: "Felipe",
                apellido: "Vargas",
                rut: "13.456.789-6",
                arriendos: 4,
            },
            {
                nombre: "Francisca",
                apellido: "Torres",
                rut: "16.789.012-4",
                arriendos: 4,
            },
            {
                nombre: "Sebastián",
                apellido: "Morales",
                rut: "11.234.567-7",
                arriendos: 3,
            },
            {
                nombre: "Valentina",
                apellido: "Castro",
                rut: "20.345.678-0",
                arriendos: 3,
            },
        ],
    },


    // Datos de agosto para probar el selector mensual
    "2026-08": {

        vehicles: [
            {
                marca: "Kia",
                modelo: "Sportage",
                arriendos: 20,
            },
            {
                marca: "Toyota",
                modelo: "Corolla Cross",
                arriendos: 17,
            },
            {
                marca: "Hyundai",
                modelo: "Tucson",
                arriendos: 14,
            },
            {
                marca: "Mazda",
                modelo: "CX-5",
                arriendos: 11,
            },
            {
                marca: "Suzuki",
                modelo: "Swift",
                arriendos: 9,
            },
            {
                marca: "Nissan",
                modelo: "Qashqai",
                arriendos: 8,
            },
            {
                marca: "Chevrolet",
                modelo: "Tracker",
                arriendos: 7,
            },
            {
                marca: "Volkswagen",
                modelo: "T-Cross",
                arriendos: 6,
            },
            {
                marca: "MG",
                modelo: "ZS",
                arriendos: 5,
            },
            {
                marca: "Peugeot",
                modelo: "2008",
                arriendos: 4,
            },
        ],

        categories: [
            {
                categoria: "SUV",
                frecuencia: 38,
            },
            {
                categoria: "Sedán",
                frecuencia: 21,
            },
            {
                categoria: "Hatchback",
                frecuencia: 17,
            },
            {
                categoria: "Pickup",
                frecuencia: 13,
            },
            {
                categoria: "Crossover",
                frecuencia: 9,
            },
            {
                categoria: "Familiar",
                frecuencia: 8,
            },
            {
                categoria: "Compacto",
                frecuencia: 7,
            },
            {
                categoria: "Van",
                frecuencia: 6,
            },
            {
                categoria: "Premium",
                frecuencia: 4,
            },
            {
                categoria: "Todoterreno",
                frecuencia: 3,
            },
        ],

        clients: [
            {
                nombre: "Juan",
                apellido: "Pérez",
                rut: "12.345.678-9",
                arriendos: 9,
            },
            {
                nombre: "Pedro",
                apellido: "Soto",
                rut: "15.234.567-8",
                arriendos: 7,
            },
            {
                nombre: "María",
                apellido: "González",
                rut: "18.456.789-2",
                arriendos: 6,
            },
            {
                nombre: "Camila",
                apellido: "Rojas",
                rut: "19.345.678-1",
                arriendos: 6,
            },
            {
                nombre: "Andrés",
                apellido: "Muñoz",
                rut: "14.567.890-3",
                arriendos: 5,
            },
            {
                nombre: "Felipe",
                apellido: "Vargas",
                rut: "13.456.789-6",
                arriendos: 5,
            },
            {
                nombre: "Daniela",
                apellido: "Contreras",
                rut: "17.234.567-5",
                arriendos: 4,
            },
            {
                nombre: "Francisca",
                apellido: "Torres",
                rut: "16.789.012-4",
                arriendos: 4,
            },
            {
                nombre: "Valentina",
                apellido: "Castro",
                rut: "20.345.678-0",
                arriendos: 3,
            },
            {
                nombre: "Sebastián",
                apellido: "Morales",
                rut: "11.234.567-7",
                arriendos: 2,
            },
        ],
    },
};


// ============================================================
// COLORES DEL GRÁFICO DE TORTA
// ============================================================

const PIE_COLORS = [
    "#2563eb",
    "#16a34a",
    "#f59e0b",
    "#dc2626",
    "#9333ea",
    "#0891b2",
    "#ea580c",
    "#4f46e5",
    "#db2777",
    "#65a30d",
];


// ============================================================
// COMPONENTE PRINCIPAL
// ============================================================

function ReportsSection() {

    const [selectedMonth, setSelectedMonth] = useState("2026-09");


    // Obtener datos correspondientes al mes seleccionado
    const report = monthlyReports[selectedMonth];


    // ========================================================
    // CALCULAR PORCENTAJES DE CATEGORÍAS
    // ========================================================

    const totalCategoryRentals = report.categories.reduce(
        (total, category) => total + category.frecuencia,
        0
    );


    const categoriesWithPercentage = report.categories.map(
        (category) => ({
            ...category,
            porcentaje:
                ((category.frecuencia / totalCategoryRentals) * 100).toFixed(1),
        })
    );


    // ========================================================
    // ASEGURAR ORDEN DE MAYOR A MENOR
    // ========================================================

    const sortedVehicles = [...report.vehicles].sort(
        (a, b) => b.arriendos - a.arriendos
    );


    const sortedClients = [...report.clients].sort(
        (a, b) => b.arriendos - a.arriendos
    );


    const sortedCategories = [...categoriesWithPercentage].sort(
        (a, b) => b.frecuencia - a.frecuencia
    );


    // ========================================================
    // DATOS PARA GRÁFICO DE VEHÍCULOS
    // ========================================================

    const vehicleChartData = sortedVehicles.map((vehicle) => ({
        nombre: `${vehicle.marca} ${vehicle.modelo}`,
        arriendos: vehicle.arriendos,
    }));


    return (

        <div className="space-y-6">


            {/* ====================================================
                CABECERA
            ===================================================== */}

            <div
                className="
                    bg-white
                    rounded-2xl
                    shadow-md
                    p-6
                    flex
                    flex-col
                    md:flex-row
                    md:items-center
                    md:justify-between
                    gap-4
                "
            >

                <div>

                    <h1 className="text-2xl font-bold text-gray-900">
                        Reportes estadísticos mensuales
                    </h1>

                    <p className="text-gray-500 mt-1">
                        Resumen de arriendos y comportamiento de clientes.
                    </p>

                </div>


                {/* SELECTOR DE MES */}

                <div className="flex items-center gap-3">

                    <label
                        htmlFor="month"
                        className="text-sm font-medium text-gray-700"
                    >
                        Mes:
                    </label>

                    <select
                        id="month"
                        value={selectedMonth}
                        onChange={(e) => setSelectedMonth(e.target.value)}
                        className="
                            border
                            border-gray-300
                            rounded-lg
                            px-4
                            py-2
                            bg-white
                            focus:outline-none
                            focus:ring-2
                            focus:ring-blue-500
                        "
                    >

                        <option value="2026-09">
                            Septiembre 2026
                        </option>

                        <option value="2026-08">
                            Agosto 2026
                        </option>

                    </select>

                </div>

            </div>


            {/* ====================================================
                VEHÍCULOS MÁS ARRENDADOS
            ===================================================== */}

            <div className="bg-white rounded-2xl shadow-md p-6">

                <div className="mb-6">

                    <h2 className="text-xl font-bold text-gray-900">
                        Vehículos más arrendados
                    </h2>

                    <p className="text-sm text-gray-500 mt-1">
                        Vehículos con mayor cantidad de arriendos durante el
                        mes seleccionado.
                    </p>

                </div>


                {/* GRÁFICO */}

                <div className="w-full h-[420px]">

                    <ResponsiveContainer width="100%" height="100%">

                        <BarChart
                            data={vehicleChartData}
                            layout="vertical"
                            margin={{
                                top: 10,
                                right: 30,
                                left: 30,
                                bottom: 10,
                            }}
                        >

                            <CartesianGrid strokeDasharray="3 3" />

                            <XAxis
                                type="number"
                                allowDecimals={false}
                            />

                            <YAxis
                                type="category"
                                dataKey="nombre"
                                width={160}
                            />

                            <Tooltip />

                            <Bar
                                dataKey="arriendos"
                                name="Arriendos"
                                fill="#2563eb"
                                radius={[0, 6, 6, 0]}
                            />

                        </BarChart>

                    </ResponsiveContainer>

                </div>

                

            </div>


            {/* ====================================================
                CATEGORÍAS + CLIENTES
            ===================================================== */}

            <div className="grid grid-cols-1 xl:grid-cols-2 gap-6">


                {/* ==================================================
                    CATEGORÍAS
                =================================================== */}

                <div className="bg-white rounded-2xl shadow-md p-6">

                    <div className="mb-4">

                        <h2 className="text-xl font-bold text-gray-900">
                            Categorías más utilizadas
                        </h2>

                        <p className="text-sm text-gray-500 mt-1">
                            Distribución de los arriendos por categoría de
                            vehículo.
                        </p>

                    </div>


                    {/* GRÁFICO DE TORTA */}

                    <div className="w-full h-[350px]">

                        <ResponsiveContainer width="100%" height="100%">

                            <PieChart>

                                <Pie
                                    data={sortedCategories}
                                    dataKey="frecuencia"
                                    nameKey="categoria"
                                    cx="50%"
                                    cy="50%"
                                    outerRadius={110}
                                    label={({ categoria, porcentaje }) =>
                                        `${categoria} ${porcentaje}%`
                                    }
                                >

                                    {sortedCategories.map(
                                        (category, index) => (

                                            <Cell
                                                key={`cell-${index}`}
                                                fill={
                                                    PIE_COLORS[
                                                        index %
                                                        PIE_COLORS.length
                                                    ]
                                                }
                                            />

                                        )
                                    )}

                                </Pie>

                                <Tooltip />

                                <Legend />

                            </PieChart>

                        </ResponsiveContainer>

                    </div>


                    {/* TABLA DE FRECUENCIA */}

                    <div className="overflow-x-auto mt-4">

                        <table className="min-w-full border border-gray-200 rounded-lg overflow-hidden">

                            <thead className="bg-gray-100">

                                <tr>

                                    <th className="px-4 py-3 text-left">
                                        Categoría
                                    </th>

                                    <th className="px-4 py-3 text-center">
                                        Frecuencia
                                    </th>

                                    <th className="px-4 py-3 text-center">
                                        Porcentaje
                                    </th>

                                </tr>

                            </thead>

                            <tbody>

                                {sortedCategories.map((category) => (

                                    <tr
                                        key={category.categoria}
                                        className="border-t hover:bg-gray-50"
                                    >

                                        <td className="px-4 py-3">
                                            {category.categoria}
                                        </td>

                                        <td className="px-4 py-3 text-center font-semibold">
                                            {category.frecuencia}
                                        </td>

                                        <td className="px-4 py-3 text-center">
                                            {category.porcentaje}%
                                        </td>

                                    </tr>

                                ))}

                            </tbody>

                        </table>

                    </div>

                </div>


                {/* ==================================================
                    CLIENTES MÁS FRECUENTES
                =================================================== */}

                <div className="bg-white rounded-2xl shadow-md p-6">

                    <div className="mb-6">

                        <h2 className="text-xl font-bold text-gray-900">
                            Clientes más frecuentes
                        </h2>

                        <p className="text-sm text-gray-500 mt-1">
                            Top 10 clientes con mayor cantidad de arriendos
                            durante el mes.
                        </p>

                    </div>


                    {/* LISTA DE CLIENTES */}

                    <div className="space-y-3">

                        {sortedClients.slice(0, 10).map(
                            (client, index) => (

                                <div
                                    key={client.rut}
                                    className="
                                        flex
                                        items-center
                                        justify-between
                                        border
                                        border-gray-200
                                        rounded-xl
                                        p-4
                                        hover:bg-gray-50
                                        transition
                                    "
                                >

                                    <div className="flex items-center gap-4">

                                        {/* POSICIÓN */}

                                        <div
                                            className="
                                                w-9
                                                h-9
                                                flex
                                                items-center
                                                justify-center
                                                rounded-full
                                                bg-blue-100
                                                text-blue-700
                                                font-bold
                                            "
                                        >
                                            {index + 1}
                                        </div>


                                        {/* CLIENTE */}

                                        <div>

                                            <p className="font-semibold text-gray-900">

                                                {client.nombre}{" "}
                                                {client.apellido}

                                            </p>

                                            <p className="text-sm text-gray-500">

                                                RUT: {client.rut}

                                            </p>

                                        </div>

                                    </div>


                                    {/* CANTIDAD */}

                                    <div className="text-right">

                                        <p className="text-lg font-bold text-blue-600">
                                            {client.arriendos}
                                        </p>

                                        <p className="text-xs text-gray-500">
                                            arriendos
                                        </p>

                                    </div>

                                </div>

                            )
                        )}

                    </div>

                </div>

            </div>

        </div>
    );
}

export default ReportsSection;