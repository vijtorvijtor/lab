-- Esquema Estructurado ÓpticaLab
-- Base de datos para gestión de laboratorio óptico, inventarios, notas y kardex

CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    rol ENUM('administrador', 'operador') NOT NULL DEFAULT 'operador'
);

CREATE TABLE IF NOT EXISTS marcas (
    id_marca INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS materiales (
    id_material INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS tratamientos (
    id_tratamiento INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,
    precio_base DECIMAL(10,2) NOT NULL DEFAULT 0.00
);

CREATE TABLE IF NOT EXISTS graduaciones (
    id_grad INT AUTO_INCREMENT PRIMARY KEY,
    esf DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    cil DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    adi DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    INDEX idx_grad_esf_cil_adi (esf, cil, adi)
);

CREATE TABLE IF NOT EXISTS clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    optica VARCHAR(100) DEFAULT '',
    telefono VARCHAR(20) DEFAULT '',
    email VARCHAR(100) DEFAULT '',
    direccion VARCHAR(255) DEFAULT '',
    rfc VARCHAR(20) DEFAULT ''
);

CREATE TABLE IF NOT EXISTS micas (
    id_mica INT AUTO_INCREMENT PRIMARY KEY,
    id_grad INT NOT NULL,
    id_marca INT NOT NULL,
    id_material INT NOT NULL,
    id_tratamiento INT NOT NULL,
    vision ENUM('Mono', 'Bifocal', 'Progresivo') DEFAULT 'Mono',
    serie VARCHAR(50) DEFAULT '',
    ubicacion VARCHAR(50) NOT NULL DEFAULT 'Cajon 1',
    stock_actual INT NOT NULL DEFAULT 0,
    stock_minimo INT NOT NULL DEFAULT 2,
    precio_costo DECIMAL(11,2) DEFAULT 0.00,
    precio_venta DECIMAL(11,2) DEFAULT 0.00,
    FOREIGN KEY (id_grad) REFERENCES graduaciones(id_grad),
    FOREIGN KEY (id_marca) REFERENCES marcas(id_marca),
    FOREIGN KEY (id_material) REFERENCES materiales(id_material),
    FOREIGN KEY (id_tratamiento) REFERENCES tratamientos(id_tratamiento),
    INDEX idx_micas_busqueda (id_marca, id_tratamiento, id_grad, ubicacion)
);

CREATE TABLE IF NOT EXISTS notas (
    id_nota INT AUTO_INCREMENT PRIMARY KEY,
    id_cliente INT NOT NULL,
    fecha_apertura DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estatus ENUM('abierta', 'cerrada', 'cancelada') NOT NULL DEFAULT 'abierta',
    FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente)
);

CREATE TABLE IF NOT EXISTS partidas (
    id_partida INT AUTO_INCREMENT PRIMARY KEY,
    id_nota INT NOT NULL,
    tipo_partida VARCHAR(50) NOT NULL DEFAULT 'mica',
    id_mica INT DEFAULT NULL,
    cantidad INT NOT NULL DEFAULT 1,
    descripcion VARCHAR(150) NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    descuento_porcentaje DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    fecha_partida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_nota) REFERENCES notas(id_nota) ON DELETE CASCADE,
    INDEX idx_partidas_nota (id_nota)
);

CREATE TABLE IF NOT EXISTS abonos (
    id_abono INT AUTO_INCREMENT PRIMARY KEY,
    id_nota INT NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    forma_pago VARCHAR(50) NOT NULL DEFAULT 'Efectivo',
    FOREIGN KEY (id_nota) REFERENCES notas(id_nota) ON DELETE CASCADE,
    INDEX idx_abonos_nota (id_nota)
);

CREATE TABLE IF NOT EXISTS kardex (
    id_kardex INT AUTO_INCREMENT PRIMARY KEY,
    id_mica INT NOT NULL,
    tipo_movimiento ENUM('entrada', 'salida', 'ajuste') NOT NULL,
    cantidad INT NOT NULL,
    stock_anterior INT NOT NULL,
    stock_nuevo INT NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    motivo VARCHAR(255) DEFAULT '',
    FOREIGN KEY (id_mica) REFERENCES micas(id_mica) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS servicios_catalogo (
    id_servicio INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL UNIQUE,
    precio_base DECIMAL(10,2) NOT NULL DEFAULT 0.00
);