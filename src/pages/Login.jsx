import { User, Lock, LogIn } from "lucide-react";
import { Link, useNavigate} from "react-router-dom";
import { useState } from "react";
import AlertModal from "../components/AlertModal";
import Users from "../components/Users";



function Login() {

  const navigate = useNavigate();
  const [credentials, setCredentials] = useState({
    correo: "",
    password: "",
  });

  const [alert, setAlert] = useState({
    open: false,
    title: "",
    description: "",
  });


  const handleChange = (e) => {
    const { name, value } = e.target;

    setCredentials((prev) => ({
      ...prev,
      [name]: value,
    }));
  };


  const handleLogin = (e) => {
    e.preventDefault();

    const user = Users.find(
      (user) =>
        user.correo === credentials.correo &&
        user.password === credentials.password
    );

    if (!user) {
      setAlert({
        open: true,
        title: "Credenciales inválidas",
        description:
          "El correo o la contraseña ingresados no son correctos.",
      });

      return;
    }
    navigate(`/dashboard/${user.id}`);

  };


  return (
    <div className="min-h-screen bg-gray-100 flex items-center justify-center px-6">

      <div className="w-full max-w-md bg-white rounded-2xl shadow-lg p-8">

        <div className="text-center mb-8">

          <h1 className="text-3xl font-bold text-blue-900">
            Rent a Car
          </h1>

          <p className="text-gray-500 mt-2">
            Iniciar sesión
          </p>

        </div>


        <form
          onSubmit={handleLogin}
          className="space-y-5"
        >

          <div>

            <label className="block mb-2 font-medium">
              Correo
            </label>

            <div className="flex items-center border rounded-lg px-3">

              <User
                className="text-gray-400"
                size={20}
              />

              <input
                type="text"
                name="correo"
                value={credentials.correo}
                onChange={handleChange}
                placeholder="Ingrese su correo"
                className="w-full p-3 outline-none"
              />

            </div>

          </div>


          <div>

            <label className="block mb-2 font-medium">
              Contraseña
            </label>

            <div className="flex items-center border rounded-lg px-3">

              <Lock
                className="text-gray-400"
                size={20}
              />

              <input
                type="password"
                name="password"
                value={credentials.password}
                onChange={handleChange}
                placeholder="Ingrese su contraseña"
                className="w-full p-3 outline-none"
              />

            </div>

          </div>


          <button
            type="submit"
            className="w-full bg-blue-900 hover:bg-blue-800 transition text-white py-3 rounded-lg flex justify-center items-center gap-2"
          >

            <LogIn size={20} />

            Iniciar sesión

          </button>


        </form>


        <div className="text-center mt-6">

          <Link
            to="/"
            className="text-blue-700 hover:underline"
          >
            Volver al catálogo
          </Link>

        </div>

      </div>


      <AlertModal
        open={alert.open}
        title={alert.title}
        description={alert.description}
        onClose={() =>
          setAlert((prev) => ({
            ...prev,
            open: false,
          }))
        }
      />

    </div>
  );
}

export default Login;