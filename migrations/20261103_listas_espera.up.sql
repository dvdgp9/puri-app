-- Listas de espera compartidas por los coordinadores de un centro.
-- Una lista se aplica a una o varias actividades y puede moverse a otras
-- (por ejemplo, al empezar un curso nuevo) sin perder a las personas.
CREATE TABLE listas_espera (
    id INT AUTO_INCREMENT PRIMARY KEY,
    centro_id INT NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    created_by_admin_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_listas_espera_centro FOREIGN KEY (centro_id) REFERENCES centros(id) ON DELETE CASCADE,
    CONSTRAINT fk_listas_espera_admin FOREIGN KEY (created_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_listas_espera_centro (centro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lista_espera_actividades (
    lista_id INT NOT NULL,
    actividad_id INT NOT NULL,
    PRIMARY KEY (lista_id, actividad_id),
    CONSTRAINT fk_lista_actividades_lista FOREIGN KEY (lista_id) REFERENCES listas_espera(id) ON DELETE CASCADE,
    CONSTRAINT fk_lista_actividades_actividad FOREIGN KEY (actividad_id) REFERENCES actividades(id) ON DELETE CASCADE,
    INDEX idx_lista_actividades_actividad (actividad_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- El orden de llegada es la marca temporal del formulario.
CREATE TABLE lista_espera_personas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lista_id INT NOT NULL,
    marca_temporal DATETIME NULL,
    nombre VARCHAR(100) NOT NULL,
    apellidos VARCHAR(150) NOT NULL,
    fecha_nacimiento DATE NULL,
    tutor VARCHAR(200) NULL,
    piscina VARCHAR(150) NULL,
    telefono VARCHAR(50) NULL,
    email VARCHAR(150) NULL,
    estado ENUM('espera', 'asignada', 'no_interesa') NOT NULL DEFAULT 'espera',
    updated_by_admin_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_lista_personas_lista FOREIGN KEY (lista_id) REFERENCES listas_espera(id) ON DELETE CASCADE,
    CONSTRAINT fk_lista_personas_admin FOREIGN KEY (updated_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_lista_personas_orden (lista_id, marca_temporal, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial compartido: "he llamado y no contesta", cambios de estado, plazas.
CREATE TABLE lista_espera_comentarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    persona_id INT NOT NULL,
    admin_id INT NULL,
    texto TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_lista_comentarios_persona FOREIGN KEY (persona_id) REFERENCES lista_espera_personas(id) ON DELETE CASCADE,
    CONSTRAINT fk_lista_comentarios_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_lista_comentarios_persona (persona_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plazas adjudicadas: en qué actividades se inscribió a la persona.
CREATE TABLE lista_espera_plazas (
    persona_id INT NOT NULL,
    actividad_id INT NOT NULL,
    inscrito_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (persona_id, actividad_id),
    CONSTRAINT fk_lista_plazas_persona FOREIGN KEY (persona_id) REFERENCES lista_espera_personas(id) ON DELETE CASCADE,
    CONSTRAINT fk_lista_plazas_actividad FOREIGN KEY (actividad_id) REFERENCES actividades(id) ON DELETE CASCADE,
    CONSTRAINT fk_lista_plazas_inscrito FOREIGN KEY (inscrito_id) REFERENCES inscritos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
