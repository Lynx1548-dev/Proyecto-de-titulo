import { useNavigate, useParams } from "react-router-dom";
import { ArrowLeft } from "lucide-react";
import CustomerForm from "../components/CustomerForm";
import { useState } from "react";
import AlertModal from "../components/AlertModal";
import users from "../components/Users";

function ModifyStaff() {
    const navigate = useNavigate();
    const { id } = useParams();

    const user = users.find(
        (u) => u.id === Number(id)
    );

    // Si el usuario no existe
    if (!user) {
        return (
            <div className="min-h-screen flex justify-center items-center">
                <div className="bg-white shadow-lg rounded-xl p-8 text-center">
                    <h2 className="text-2xl font-bold mb-4">
                        Usuario no encontrado
                    </h2>

                    <button
                        onClick={() => navigate(-1)}
                        className="bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700"
                    >
                        Volver
                    </button>
                </div>
            </div>
        );
    }

    const titulo = "Modificar datos personales";

    const [alertOpen, setAlertOpen] = useState(false);
    const [alertTitle, setAlertTitle] = useState("");
    const [alertDescription, setAlertDescription] = useState("");

    const [formData, setFormData] = useState({
        nombre: user.nombre,
        apellido: user.apellido,
        rut: user.rut,
        correo: user.correo,
        telefono: user.telefono,
        password: user.password,
        confirmPassword: user.password,
    });

    const handleChange = (e) => {
        setFormData({
            ...formData,
            [e.target.name]: e.target.value,
        });
    };

    const handleSubmit = () => {

        if (Object.values(formData).some(valor => valor.trim() === "")) {
            setAlertTitle("Campos incompletos");
            setAlertDescription("Debe completar todos los campos.");
            setAlertOpen(true);
            return;
        }

        if (formData.password !== formData.confirmPassword) {
            setAlertTitle("Error");
            setAlertDescription("Las contraseñas no coinciden.");
            setAlertOpen(true);
            return;
        }

        // Aquí luego reemplazaremos esto por una petición al backend.

        console.log("Usuario actualizado:");
        console.log(formData);

        setAlertTitle("Empleado actualizado");
        setAlertDescription("Los datos del empleado fueron modificados correctamente.");
        setAlertOpen(true);
    };

    return (
        <>
            <div className="min-h-screen bg-gray-100 flex justify-center py-10 px-6">
                <div className="w-full max-w-2xl space-y-6">

                    <button
                        onClick={() => navigate(-1)}
                        className="flex items-center gap-2 text-blue-600 hover:text-blue-800 font-medium"
                    >
                        <ArrowLeft size={20} />
                        Volver al panel
                    </button>

                    <CustomerForm
                        titulo={titulo}
                        formData={formData}
                        handleChange={handleChange}
                    />

                    <div className="bg-white rounded-2xl shadow-lg p-6">
                        <h2 className="text-2xl font-bold mb-6">
                            Modificar contraseña
                        </h2>

                        <div className="space-y-5">

                            <div>
                                <label className="block font-medium mb-2">
                                    Contraseña
                                </label>

                                <input
                                    type="password"
                                    name="password"
                                    value={formData.password}
                                    onChange={handleChange}
                                    placeholder="Ingrese una contraseña"
                                    className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                />
                            </div>

                            <div>
                                <label className="block font-medium mb-2">
                                    Confirmar contraseña
                                </label>

                                <input
                                    type="password"
                                    name="confirmPassword"
                                    value={formData.confirmPassword}
                                    onChange={handleChange}
                                    placeholder="Repita la contraseña"
                                    className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                />
                            </div>

                        </div>
                    </div>

                    <button
                        className="w-full bg-blue-600 text-white py-3 rounded-xl hover:bg-blue-700 transition"
                        onClick={handleSubmit}
                    >
                        Guardar cambios
                    </button>

                </div>
            </div>

            <AlertModal
                open={alertOpen}
                title={alertTitle}
                description={alertDescription}
                onClose={() => setAlertOpen(false)}
            />
        </>
    );
}

export default ModifyStaff;