import users from "../components/Users";
import {  Search, Pencil, Trash2, UserPlus } from "lucide-react";
import { useState } from "react";
import { useNavigate } from "react-router-dom";

function EmployeesSection() {
    const navigate = useNavigate();
    const [search, setSearch] = useState("");

    const filteredUsers = users.filter((user) =>
        `${user.nombre} ${user.apellido}`
            .toLowerCase()
            .includes(search.toLowerCase()) ||
        user.rut.toLowerCase().includes(search.toLowerCase())
    );
    return (
        <div className="bg-white rounded-2xl shadow-md p-6">
            
                <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">

                    <div className="flex-1 relative max-w-md">
                        <Search
                            size={18}
                            className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
                        />

                        <input
                            type="text"
                            placeholder="Buscar por nombre o RUT..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="w-full border rounded-lg py-2 pl-10 pr-4 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>

                    <button 
                    className="flex items-center justify-center gap-2 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition"
                    onClick = {() => navigate('/register')}>
                        <UserPlus size={20} />
                        Agregar empleado
                    </button>

                </div>

            {/* Tabla */}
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
                                Correo
                            </th>

                            <th className="px-4 py-3 text-left font-semibold">
                                Teléfono
                            </th>

                            <th className="px-4 py-3 text-left font-semibold">
                                Cargo
                            </th>

                            <th className="px-4 py-3 text-center font-semibold">
                                Acciones
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        {filteredUsers.map((user) => (
                            <tr
                                key={user.id}
                                className="border-t hover:bg-gray-50 transition"
                            >
                                <td className="px-4 py-3">
                                    {user.nombre}
                                </td>

                                <td className="px-4 py-3">
                                    {user.apellido}
                                </td>

                                <td className="px-4 py-3">
                                    {user.rut}
                                </td>

                                <td className="px-4 py-3">
                                    {user.correo}
                                </td>

                                <td className="px-4 py-3">
                                    {user.telefono}
                                </td>

                                <td className="px-4 py-3 capitalize">
                                    {user.rol}
                                </td>

                                <td className="px-4 py-3">
                                    <div className="flex justify-center gap-2">
                                        <button
                                            className="p-2 rounded-lg bg-blue-500 text-white hover:bg-blue-600 transition"
                                            title="Editar empleado"
                                            onClick={() => navigate(`/modificar/${user.id}`)}
                                        >
                                            <Pencil size={18} />
                                        </button>

                                        <button
                                            className="p-2 rounded-lg bg-red-500 text-white hover:bg-red-600 transition"
                                            title="Eliminar empleado"
                                        >
                                            <Trash2 size={18} />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export default EmployeesSection;