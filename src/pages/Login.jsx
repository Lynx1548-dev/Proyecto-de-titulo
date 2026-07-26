import { User, Lock, LogIn } from "lucide-react";
import { Link } from "react-router-dom";

function Login() {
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

        <form className="space-y-5">

          <div>
            <label className="block mb-2 font-medium">
              Usuario
            </label>

            <div className="flex items-center border rounded-lg px-3">
              <User className="text-gray-400" size={20} />

              <input
                type="text"
                placeholder="Ingrese su usuario"
                className="w-full p-3 outline-none"
              />
            </div>
          </div>

          <div>
            <label className="block mb-2 font-medium">
              Contraseña
            </label>

            <div className="flex items-center border rounded-lg px-3">
              <Lock className="text-gray-400" size={20} />

              <input
                type="password"
                placeholder="Ingrese su contraseña"
                className="w-full p-3 outline-none"
              />
            </div>
          </div>

          <button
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
    </div>
  );
}

export default Login;