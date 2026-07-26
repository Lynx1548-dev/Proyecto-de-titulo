import {
  CarFront,
  ClipboardList,
  CalendarDays,
  Users,
  BarChart3,
} from "lucide-react";

import SidebarItem from "./SidebarItem";

function DashboardSidebar({ role, section, setSection }) {
  return (
    <aside className="w-72 min-h-screen bg-white shadow-md">

      {/* Perfil */}
      <div className="p-6 border-b">

        <div className="flex items-center gap-4">

          <div className="w-14 h-14 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xl font-bold">
            NA
          </div>

          <div>
            <h2 className="font-semibold text-lg">
              Nicolás Araya
            </h2>

            <p className="text-gray-500 text-sm">
              {role}
            </p>
          </div>

        </div>

      </div>

      {/* Menú */}
      <nav className="flex flex-col p-4 gap-2">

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
          text="Gestionar Reservas"
          active={section === "reservas"}
          onClick={() => setSection("reservas")}
        />

        {role === "Administrador" && (
          <SidebarItem
            icon={<Users size={20} />}
            text="Gestionar Empleados"
            active={section === "empleados"}
            onClick={() => setSection("empleados")}
          />
        )}

        <SidebarItem
          icon={<BarChart3 size={20} />}
          text="Reportes"
          active={section === "reportes"}
          onClick={() => setSection("reportes")}
        />

      </nav>

    </aside>
  );
}

export default DashboardSidebar;