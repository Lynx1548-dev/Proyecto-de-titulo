import { useNavigate } from "react-router-dom";
import { ArrowLeft } from "lucide-react";
import CustomerForm from "../components/CustomerForm";
import { useState } from "react";
import AlertModal from "../components/AlertModal";

function Register() {
  const navigate = useNavigate();
  const titulo = "Datos personales";
  const [alertOpen, setAlertOpen] = useState(false);
  const [alertTitle, setAlertTitle] = useState("");
  const [alertDescription, setAlertDescription] = useState("");

  const [formData, setFormData] = useState({
      nombre: "",
      apellido: "",
      rut: "",
      correo: "",
      telefono: "",
      password: "",
      confirmPassword: "",
  });
  const handleChange = (e) => {
      setFormData({
          ...formData,
          [e.target.name]: e.target.value,
      });
  };

  const handleSubmit = () => {

      if (Object.values(formData).some((valor) => valor.trim() === "")) {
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

  };

  return (
    <>
      <div className="min-h-screen bg-gray-100 flex justify-center py-10 px-6">
      <div className="w-full max-w-2xl space-y-6">

        <button
          onClick={() => navigate("/dashboard")}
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
            Crear contraseña
          </h2>

          <div className="space-y-5">


            <div>
              <label className="block font-medium mb-2">
                Contraseña
              </label>

              <input
                type="password"
                name = "password"
                value = {formData.password}
                onChange = {handleChange}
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
                name = "confirmPassword"
                value = {formData.confirmPassword}
                onChange = {handleChange}
                placeholder="Repita la contraseña"
                className="w-full border rounded-lg p-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
              />
            </div>

          </div>
        </div>

        <button 
        className="w-full bg-blue-600 text-white py-3 rounded-xl hover:bg-blue-700 transition"
        onClick={handleSubmit}>
          Crear cuenta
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

export default Register;