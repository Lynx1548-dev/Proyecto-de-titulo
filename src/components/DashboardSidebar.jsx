import {
  CarFront,
  ClipboardList,
  CalendarDays,
  Users,
  BarChart3,                                                        
} from "lucide-react";

import SidebarItem from "./SidebarItem";
import LogoutButton from "./LogoutButton";


function DashboardSidebar({ user, section, setSection, sidebarOpen }) {

  return (
    <aside
        className={`
            ${sidebarOpen ? "w-72" : "w-0"}
            min-h-screen
            bg-white
            shadow-md
            flex
            flex-col
            overflow-hidden
            transition-all
            duration-300
        `}
    >


      {/* Perfil */}
      <div className="p-6 border-b min-w-[18rem]">

        <div className="flex items-center gap-4">

          <div className="w-14 h-14 shrink-0 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xl font-bold">
            {user.nombre.charAt(0)}
            {user.apellido.charAt(0)}
          </div>

          <div>
            <h2 className="font-semibold text-lg">
              {user.nombre} {user.apellido}
            </h2>

            <p className="text-gray-500 text-sm">
              {user.rol}
            </p>
          </div>

        </div>

      </div>

      {/* Menú */}
      <nav className="flex flex-col p-4 gap-2 flex-1 min-w-[18rem]">

        <SidebarItem
          icon={<CarFront size={20} />}
          text="Gestionar Vehículos"
          active={section === "vehiculos"}
          onClick={() => setSection("vehiculos")}
        />

        <SidebarItem
          icon={<ClipboardList size={20} />}
          text="Gestionar Solicitudes"
          active={section === "solicitudes"}
          onClick={() => setSection("solicitudes")}
        />

        <SidebarItem
          icon={<CalendarDays size={20} />}
          text="Gestionar Arriendos"
          active={section === "reservas"}
          onClick={() => setSection("reservas")}
        />

        <SidebarItem
          icon={<CalendarDays size={20} />}
          text="Gestionar Mantenciones"
          active={section === "mantenimiento"}
          onClick={() => setSection("mantenimiento")}
        />

        {user.rol === "Administrador" && (
          <SidebarItem
            icon={<Users size={20} />}
            text="Gestionar Empleados"
            active={section === "empleados"}
            onClick={() => setSection("empleados")}
          />
        )}

        <SidebarItem
          icon={<Users size={20} />}
          text="Gestionar Clientes"
          active={section === "clientes"}
          onClick={() => setSection("clientes")}
        />

        <SidebarItem
          icon={<BarChart3 size={20} />}
          text="Reportes"
          active={section === "reportes"}
          onClick={() => setSection("reportes")}
        />

      </nav>

      {/* Logout */}
      <div className="p-4 border-t min-w-[18rem]">

        <LogoutButton
          onLogout={() => {
            console.log("Usuario cerró sesión");
          }}
        />

      </div>

    </aside>
  );
}

export default DashboardSidebar;