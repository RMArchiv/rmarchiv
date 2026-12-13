<?php

return [
    'title' => 'Todos mis datos de biblioteca',
    'scope' => 'Biblioteca, colecciones y sus adjuntos, tiempo de juego, consentimiento y partidas guardadas. Se conservan tu cuenta y otras contribuciones.',
    'export' => 'Exportar datos P04',
    'format' => 'El archivo NDJSON contiene un registro por línea. Los datos binarios se codifican sin pérdida en Base64; se identifican los adjuntos ausentes o ilegibles. La exportación no es una instantánea atómica. Guárdala de forma privada.',
    'backup' => 'La eliminación afecta a los datos activos del servidor. Pueden seguir existiendo copias de seguridad antiguas, copias descargadas y partidas locales del navegador. La restauración debe respetar las eliminaciones; no se garantiza la eliminación inmediata de todas las copias de seguridad.',
    'resource_favorites' => 'Si existen, la exportación incluye tus recursos favoritos privados con su ID y fecha de guardado. La eliminación P04 también borra estos favoritos; los recursos permanecen.',
    'resource_collections' => 'Si existen, la exportación incluye también tus colecciones privadas de recursos, nombres y vínculos. La eliminación P04 borra estas colecciones y vínculos, no los recursos.',
    'lost_game_export' => 'Si existen, la exportación incluye también tus propios avisos de recuperación y las acciones de moderación atribuidas a ti. Se excluyen las fuentes privadas y los avisos de otras personas. La eliminación P04 borra el texto y la atribución de tus avisos. Se conservan las filas históricas vinculadas sin texto ni atribución. Las acciones de moderación todavía quedan excluidas; contacta con el operador.',
    'erase' => 'Eliminar todos los datos P04',
    'warning' => 'También se eliminan tus colecciones públicas, su contenido, tus adjuntos almacenados y todas las partidas del servidor. Detén los reproductores y cierra las demás ventanas de edición antes de continuar. Se revoca el consentimiento de tiempo de juego comunitario.',
    'retry' => 'Si se produce un error, los registros de la base de datos pueden haberse eliminado mientras quedan archivos por limpiar. Recarga la página y repite la eliminación. Contacta con el operador si persisten los errores.',
    'confirm' => 'Confirmo la eliminación permanente de estos datos.',
    'erased' => 'Los datos P04 se han eliminado del almacenamiento activo.',
    'suspended' => 'Para acceder a tus datos o eliminarlos durante una suspensión, contacta con el operador en webmaster@rmarchiv.de. No envíes contraseñas ni partidas por correo electrónico.',
    'legacy' => 'Los archivos públicos históricos sin propiedad verificada y las vinculaciones contradictorias requieren revisión del operador. No se atribuyen automáticamente a una cuenta.',
    'barrier' => 'Se conservan los valores mínimos de protección contra repeticiones y la retirada del consentimiento para impedir que vuelvan a aplicarse solicitudes de tiempo de juego antiguas.',
    'failed' => 'No se ha podido confirmar toda la eliminación. Comprueba la exportación actual y repite la eliminación si es necesario. Si persisten los errores, contacta con el operador.',
];
