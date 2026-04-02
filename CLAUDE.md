# Project Rules: VenueFlow Engine (Agnostic Event Management)

## 1. Visión del Producto
Desarrollar un motor de eventos y reservas para WordPress/WooCommerce de alto rendimiento, similar a Fooevents, diseñado para manejar flujos de inventario complejos, seating y puntos de venta físicos (POS) de forma abstracta y modular.

## 2. Arquitectura de Dominio (Domain-Driven Design)
El sistema debe desacoplar la lógica de negocio de la implementación del cliente:
- **Resources:** Entidades con capacidad limitada (Salas, Planetarios, Auditorios).
- **Schedules:** Reglas de recurrencia y slots de tiempo vinculados a Recursos.
- **Inventory Engine:** Controlador central que valida disponibilidad atómica antes de la creación de la orden.
- **Issuance Rules:** Lógica para generar tickets (Individuales, Bulk/Grupos, Cortesías).

## 3. Especificaciones Técnicas (Strict Stack)
- **Namespace:** `VenueFlow\Core` (Plugin agnóstico).
- **Database Logic:** - `vf_resources`: Definición de espacios y capacidades base.
    - `vf_slots`: Instancias de tiempo con capacidad dinámica y `meta_data`.
    - `vf_tickets`: Registro de asistentes, estados de check-in y UUIDs.
- **WC Compatibility:** Soporte mandatorio para HPOS y Data Stores personalizados.

## 4. Requisitos de Funcionalidad Abstraída
- **Dynamic Capacity:** La capacidad por slot debe ser editable individualmente sin afectar la plantilla maestra (Master Schedule).
- **Unified Inventory:** El POS y la Web consumen del mismo Inventory Engine mediante una API interna robusta.
- **Seating Support:** Estructura de datos basada en coordenadas/IDs para mapas de asientos (activable por recurso).
- **Courtesy System:** Soporte para transacciones de costo cero con campos de auditoría obligatorios definibles por el usuario.
- **Extensible Check-in:** Sistema de validación vía REST API preparado para PWA o dispositivos externos.

## 5. Reglas de Desarrollo para Claude
- **Agnosticismo:** No asumas nombres de salas o tipos de eventos fijos. Todo debe ser configurable vía UI/Settings.
- **Performance:** Las consultas de disponibilidad deben optimizarse para evitar Race Conditions en ventas de alta demanda.
- **Clean Code:** Seguir PSR-12. Separar claramente el Core (Lógica) de los Adapters (WooCommerce, API, POS).
- **Frontend:** Uso de Interactivity API para componentes reactivos en el frontend y @wordpress/components en el admin.