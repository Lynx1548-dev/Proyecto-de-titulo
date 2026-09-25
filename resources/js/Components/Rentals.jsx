const rentals = [
    {
        id: 1,

        cliente: {
            nombre: "Juan",
            apellido: "Pérez",
            correo: "juan.perez@gmail.com",
            telefono: "+569 1234 5678"
        },

        vehiculo: {
            marca: "Toyota",
            modelo: "Corolla Cross",
            patente: "ABCD12"
        },

        fechaInicio: "2026-08-10",
        fechaFin: "2026-08-15",

        estado: "Activa"
    },

    {
        id: 2,

        cliente: {
            nombre: "María",
            apellido: "Soto",
            correo: "maria.soto@gmail.com",
            telefono: "+569 8765 4321"
        },

        vehiculo: {
            marca: "Kia",
            modelo: "Sportage",
            patente: "EFGH34"
        },

        fechaInicio: "2026-08-05",
        fechaFin: "2026-08-09",

        estado: "Finalizada"
    },

    {
        id: 3,

        cliente: {
            nombre: "Pedro",
            apellido: "González",
            correo: "pedro.gonzalez@gmail.com",
            telefono: "+569 5555 1234"
        },

        vehiculo: {
            marca: "Mazda",
            modelo: "CX-5",
            patente: "IJKL56"
        },

        fechaInicio: "2026-08-12",
        fechaFin: "2026-08-20",

        estado: "Activa"
    }
];

export default rentals;