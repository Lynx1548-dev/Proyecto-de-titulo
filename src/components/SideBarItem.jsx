function SidebarItem({ icon, text, active, onClick }) {
  return (
    <button
      onClick={onClick}
      className={`
        w-full flex items-center gap-3
        px-4 py-3 rounded-lg
        transition-all duration-200
        ${
          active
            ? "bg-blue-600 text-white shadow-md"
            : "text-gray-700 hover:bg-gray-100 hover:text-blue-600"
        }
      `}
    >
      {icon}

      <span className="font-medium">
        {text}
      </span>
    </button>
  );
}

export default SidebarItem;