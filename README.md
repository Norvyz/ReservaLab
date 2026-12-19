# ReservaLab

Desarrollé ReservaLab como parte de la evidencia **GA10-220501097-AA2-EV01**. El programa permite crear una cuenta, iniciar sesión y reservar equipos de laboratorio por turnos. Usa equipos ficticios y guarda las cuentas y reservas en SQLite.

## Cómo ejecutar el proyecto en Windows desde VS Code

**Antes de empezar:** necesitas Git, Visual Studio Code y PHP para Windows. No necesitas instalar MySQL ni configurar el PATH de PHP.

1. Desde PowerShell, en la carpeta donde quieras guardar el proyecto, ejecuta:

   ```powershell
   git clone https://github.com/Norvyz/ReservaLab.git .
   ```

   En VS Code, ve a **Archivo → Abrir carpeta** y selecciona la carpeta **ReservaLab** que acabas de clonar. Debes ver este README y la carpeta **public**.
2. **Ubica la carpeta de PHP**. Si todavía no lo tienes, descarga el [ZIP de PHP para Windows](https://www.php.net/downloads.php?os=windows) en la variante **x64 Non Thread Safe** y extrae su contenido. Dentro de esa carpeta deben verse **php.exe** y la carpeta **ext**.
3. En VS Code, abre **Terminal → Nueva terminal**. Selecciona **PowerShell** si se abre otro tipo de terminal.
4. Copia y ejecuta estas dos líneas. **Cambia solo la ruta de la primera línea** por la carpeta de PHP en tu computador. La ruta que aparece es la que usé en mi equipo; en el tuyo puede ser diferente. No añadas **php.exe** al final de esa primera línea.

```powershell
$phpDir = 'D:\Mis Archivos\Descarga\php-8.6.1-nts-Win32-vs18-x64'
& "$phpDir\php.exe" -d "extension_dir=$phpDir\ext" -d 'extension=pdo_sqlite' -S 127.0.0.1:8000 -t public
```

El comando ejecuta PHP por su ruta completa, activa SQLite para esta sesión y usa **public** como carpeta accesible desde el navegador. No hace falta agregar PHP al PATH ni instalar Composer, Node o MySQL.

5. Cuando aparezca **Development Server started**, abre [http://127.0.0.1:8000](http://127.0.0.1:8000) en el navegador. Deja la terminal abierta mientras usas la aplicación. Para detenerla, vuelve a la terminal y pulsa **Ctrl+C**.

## Cómo comprobar que funciona

Crea una cuenta ficticia, por ejemplo **aprendiz@example.com**, con una contraseña de prueba de al menos 10 caracteres. Inicia sesión, reserva un equipo para un turno disponible, cierra sesión y vuelve a entrar. La reserva debe seguir apareciendo. SQLite crea la base **data/reservalab.sqlite** al abrir la aplicación por primera vez, fuera de **public**.

**Si no arranca:** si no encuentra **php.exe**, corrige la ruta de la primera línea. Si aparece **Directory public does not exist**, vuelve a abrir en VS Code la carpeta **ReservaLab** que contiene **public**.

> Este servidor es solo para la demostración local. Que el programa arranque no reemplaza las pruebas de hardware del informe.
