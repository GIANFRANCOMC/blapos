# Frontend de Blapos

Guía de trabajo para construir y revisar interfaces del ERP conservando la identidad, densidad y estructura que ya usa Blapos.

## Crear o modificar un apartado o submódulo

Usa el [flujo y la lista de verificación de módulos](../backend/proyecto/CHECKLIST_MODULOS.md) en cada alta o modificación. Revisa el flujo, su contrato y una pantalla equivalente. En System, usa [Clientes](modulos/clientes/README.md) como referencia para formularios y listados y reutiliza los componentes FG de la superficie.

Conecta campos, contadores y mensajes al [contrato de validación](patrones/FORM_VALIDATION_CONTRACT.md). Comprueba el estado inicial, la consulta, la corrección de errores con foco y la conservación de filtros al ordenar, paginar o exportar cuando aplique. Usa la [lista de verificación de interfaz](calidad/DESIGN_CHECKLIST.md) para la revisión en escritorio y móvil.

## Guías por necesidad

| Necesidad | Guía |
| --- | --- |
| Entender la arquitectura visual y cómo extenderla | [Sistema de diseño](fundamentos/DESIGN_SYSTEM.md) |
| Consultar reglas de branding, tablas, controles y modales | [Estándares de interfaz](fundamentos/ESTANDARES_UI.md) |
| Organizar archivos Vue y JavaScript | [Arquitectura frontend](desarrollo/ARQUITECTURA_FRONTEND.md) · [Guía frontend de System](desarrollo/GUIA_SYSTEM.md) |
| Diseñar un flujo o priorizar información | [Criterios UX](patrones/UX_GUIDELINES.md) |
| Elegir color, superficie, borde o sombra | [Paleta](fundamentos/COLOR_PALETTE.md) |
| Elegir tamaño y peso por función | [Tipografía](fundamentos/TYPOGRAPHY.md) |
| Encontrar controles y variantes existentes | [Componentes](patrones/COMPONENTS.md) |
| Mantener listados y formularios del catálogo | [Catálogo comercial](patrones/CATALOGO_COMERCIAL.md) |
| Diseñar CRUD con pocos datos y acciones | [CRUD sencillos: cabecera, diez filas, editor y acciones](patrones/CRUD_SIMPLE.md) |
| Mantener tablas y flujos de almacén | [Inventario](patrones/INVENTARIO.md) |
| Consultar Productos implementado y sus flujos | [Productos: experiencia e interfaz](modulos/productos/README.md) · [Estados y mensajes](modulos/productos/ESTADOS_Y_MENSAJES.md) |
| Consultar el directorio y la ficha de clientes | [Clientes: experiencia y consultas](modulos/clientes/README.md) · [Diseño en Figma](figma/CUSTOMERS.md) |
| Consultar los diseños de Nueva venta y Listado de ventas | [Ventas en Figma](modulos/ventas/README.md) |
| Consultar el POS compacto y sus pruebas | [Rediseño y verificación de POS venta](calidad/POS_COMPACT_REVIEW.md) |
| Consultar Caja y su ruta de optimización | [Caja: experiencia y verificación](modulos/caja/README.md) |
| Reutilizar el sistema FG global | [Implementación y verificaciones](figma/IMPLEMENTACION_FG.md) · [Biblioteca Componentes: uso y registro](figma/README.md) · [Catálogo](figma/CATALOGO_COMPONENTES.md) · [Fundamentos y diccionario](figma/FUNDAMENTOS_Y_DICCIONARIO.md) · [Mensajes](figma/MENSAJES.md) |
| Componer navegación, listados, detalle o pantallas transaccionales | [Estructuras](patrones/LAYOUTS.md) |
| Cambiar el menú, los mundos o el navbar | [Navegación tenant](patrones/TENANT_NAVIGATION.md) |
| Consultar grupos, orden y opciones de menú | [Orden del menú de System](patrones/00_menu_order.md) |
| Cambiar el panel central o las vistas de error | [Interfaz de administración SaaS](desarrollo/PLATFORM_PRESENTACION.md) · [Páginas de error](patrones/ERROR_PAGES.md) |
| Resolver consultas, validación, guardado y retroalimentación | [Interacciones](patrones/INTERACTION_PATTERNS.md) |
| Mostrar errores claros y llevar al campo que se debe corregir | [Estándar de validación de formularios](patrones/FORM_VALIDATION.md) |
| Compartir límites entre backend, validación, controles y contadores | [Contrato de validación de campos](patrones/FORM_VALIDATION_CONTRACT.md) |
| Revisar teclado, contraste, reflujo y foco | [Accesibilidad](calidad/ACCESSIBILITY.md) |
| Verificar un cambio antes de entregarlo | [Lista de verificación](calidad/DESIGN_CHECKLIST.md) |
| Ver la auditoría inicial y el orden propuesto de adopción | [Auditoría](calidad/AUDIT.md) |
| Consultar la aplicación del estándar de Clientes a otros apartados | [Adopción transversal y verificaciones](calidad/PLATFORM_CUSTOMER_STANDARD_REVIEW.md) |
| Consultar referencias externas por problema de diseño | [Referencias](references/README.md) |

Los documentos de diseño organizan el acceso a los estándares vigentes. [Generalidades](../backend/desarrollo/GENERALIDADES.md) conserva los contratos transversales de implementación y las reglas de negocio. Las guías de módulo describen su aplicación concreta. El código es la fuente de los valores de los tokens y las API de los componentes. Si hay una discrepancia, comprueba el comportamiento real y actualiza la fuente correspondiente según el alcance del cambio.

Para editar estilos, consulta los [parciales y comandos de CSS](../../resources/css/System/README.md). Para cambios de API, permisos o persistencia, consulta el índice de [Backend](../backend/README.md).

## Usar la skill con Codex

Abre el proyecto Blapos y escribe `$blapos-frontend` en el mensaje, seguido del módulo y del cambio. Por ejemplo, «Usa `$blapos-frontend` para mejorar la modal de detalle de Traslados, conservando el estilo de Productos». Para una revisión sin cambios, pide «Usa `$blapos-frontend` para auditar los filtros de Control de stock y entregar solo los hallazgos».

La skill vive en [`.agents/skills/blapos-frontend/SKILL.md`](../../.agents/skills/blapos-frontend/SKILL.md) y abre las guías de este índice según la tarea.
