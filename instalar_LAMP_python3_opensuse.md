![Logo de Vibe Coding México](instalarpython.jpg)

[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.0-8892bf.svg)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](https://opensource.org/licenses/MIT)
# 🛠️ Manual de Instalación: La Maravilla de 5 USD (Edición openSUSE Leap 16)

**Stack:** LAMP (openSUSE Leap 16) + SSL Certbot + PHP 8.x + Python Flask
**Plataforma base:** Vultr VPS (o similares)

Este manual es la versión openSUSE del manual de Debian 13. Mismo objetivo: un entorno de servidor profesional, estable y económico, sin la complejidad de los hiperescaladores.

---

## ⚠️ Notas Importantes de Distribución

1. **openSUSE Leap 16 (16.0 o 16.1).** Verifica cuál tienes con `cat /etc/os-release`. Los comandos de este manual están basados en la documentación oficial y en guías de la comunidad para Leap 16; revisa siempre que los nombres de paquete existan con `zypper search`.
2. **Gestor de paquetes:** `zypper` (paquetes `.rpm`), no `apt`.
3. **Privilegios:** los comandos asumen que trabajas como `root` (así entra Vultr). Si usas otro usuario, antepón `sudo`.
4. **Vigencia:** escrito el 14 de diciembre de 2026. Con el tiempo puede estar desfasado.

---

## 🧭 Antes de empezar: por qué openSUSE y por qué hablamos de "contextos"

### ¿Por qué openSUSE si normalmente recomiendo Debian?

En mis manuales y en mi práctica recomiendo **Debian**: es estable, predecible y sin sorpresas. Este manual es la excepción: se usa **openSUSE Leap 16 en Vultr** por una **necesidad de la operación**. Ya existen servidores con versiones anteriores de openSUSE y el equipo que los mantiene los conoce. Mantener la misma familia de distribución reduce errores y curva de aprendizaje.

> **Regla práctica:** el mejor sistema operativo para un servidor es el que tu equipo sabe operar sin romperlo. Si empiezas de cero, usa Debian. Si ya tienes una flota openSUSE, sigue en openSUSE.

### Lo que cambia respecto al manual de Debian

| Tema | Debian 13 | openSUSE Leap 16 |
|---|---|---|
| Paquetes | `apt` (`.deb`) | `zypper` (`.rpm`) |
| Usuario de Apache | `www-data` | `wwwrun` (grupo `www`) |
| Raíz web | `/var/www/html` | `/srv/www/htdocs` |
| Vhosts | `sites-available` + `a2ensite` | archivos `.conf` en `/etc/apache2/vhosts.d/` (se cargan solos) |
| Logs de Apache | `/var/log/apache2/*.log` | `/var/log/apache2/*_log` |
| Paquetes PHP | `php8.4`, `php8.4-mysql` | `php8`, `php8-mysql`, `apache2-mod_php8` |
| Config de MariaDB | `/etc/mysql/mariadb.conf.d/` | `/etc/my.cnf.d/` |
| Firewall | `ufw` | `firewalld` |
| Seguridad (MAC) | AppArmor (opcional) | **SELinux por defecto**; AppArmor se puede activar después |

### ¿Qué es un "contexto" y por qué importa con los uploads?

En Linux normal, un archivo tiene dueño, grupo y permisos (`chown`, `chmod`). **SELinux agrega una etiqueta más a cada archivo y a cada proceso: el contexto.** Apache corre con su propia etiqueta y solo puede tocar los archivos cuya etiqueta se lo permita, aunque los permisos Unix digan que sí. Por eso, con SELinux, un directorio de subidas necesita una "tercera orden" (`semanage fcontext` + `restorecon`). El detalle está en el **Apéndice A**.

Dos ideas que quitan el miedo:

- **Se hace una vez por directorio, no por archivo.** Los archivos que PHP cree dentro heredan el contexto solos. Subir cinco o seis archivos varias veces al día no agrega trabajo.
- **El problema real aparece al mover o restaurar archivos por fuera de PHP**, porque `mv` conserva la etiqueta de origen. Después, corre `restorecon`.

### ¿Por qué este manual usa AppArmor?

En Leap 16 SELinux es el valor por defecto. Las versiones anteriores de openSUSE de esta operación usan AppArmor y el equipo de soporte conoce ese modelo. Cambiar las máquinas nuevas a SELinux significaría enseñar un modelo distinto y arriesgar que, ante un bloqueo que no saben diagnosticar, alguien termine apagando la protección con `setenforce 0`. **Un control de seguridad que el equipo no sabe operar acaba desactivado**, y eso es peor que uno más simple bien mantenido.

Por eso el manual cambia a AppArmor en la **sección 2**, antes de montar nada, y deja SELinux documentado en el **Apéndice A** para quien prefiera el valor por defecto.

> **Compensación:** AppArmor es más simple, pero en Apache protege menos que SELinux, y según las notas de versión de Leap 16 ya no se puede elegir en una instalación nueva (solo se activa después de instalar). Por eso el manual agrega la **sección 10: endurecimiento de uploads**, que protege sin depender del módulo de seguridad.

---

## 📋 Premisas

Antes de empezar, asegúrate de cumplir con lo siguiente:

1. **Estás en Vultr.** Si usas otro proveedor, necesitas un cliente SSH como [PuTTY](https://www.putty.org/) en lugar de la terminal web de Vultr.

2. **Tienes openSUSE Leap 16 instalado.** Verifica con `cat /etc/os-release`. Si usas otra versión (Leap 15.x, Tumbleweed) puede que necesites ajustes.

3. **Tienes acceso como `root`.**

4. **Ya compraste un dominio** (en Porkbun u otro registrar), lo apuntaste a Vultr y configuraste el VPS con openSUSE Leap 16.

5. **El dominio importa — sustitúyelo completo.** En este manual usamos `tu-dominio.com` como ejemplo. Debes reemplazarlo por el tuyo en **todos** los scripts, incluyendo la extensión. Si compraste `patitodehule.com.mx`, cada aparición de `tu-dominio.com` se convierte en `patitodehule.com.mx`.

6. **Haz un snapshot en Vultr antes de la sección 2.** Si algo sale mal al cambiar el módulo de seguridad, regresas en minutos.

> **Antes de empezar:** Abre un bloc de notas o Word en blanco y guárdalo. Lo usarás para anotar temporalmente tu IP y contraseña del servidor.

---

## 🖥️ Cómo entrar al servidor (Vultr)

1. Entra a Vultr, ve a tu lista de instancias y da clic en los tres puntos de tu servidor → **Server Details**.
2. Copia el **password** y la **IP Address** y pégalos en tu bloc de notas.
3. Da clic en el ícono del monitor (parte superior) para abrir la terminal web (noVNC).
4. En la terminal web, da clic en la pestaña gris del lado izquierdo → aparece un ícono de **clipboard**. Ahí pegas los comandos que siguen.
5. Inicia sesión con usuario `root` y el password que copiaste. No olvides dar **Enter** después de cada comando.

> **Tips de la terminal:**
> - Ve paso por paso. A veces uno es más rápido que el internet.
> - El prompt `#_` (cursor parpadeante) indica que el servidor está listo para el siguiente comando.
> - Las líneas que empiezan con `#` en los scripts son **comentarios**: no las necesitas ejecutar.
> - **Deja la terminal noVNC a la mano.** Si algo falla con el arranque o la red, es tu acceso de emergencia.

---

## 1. Actualización del Sistema

Actualizamos los repositorios y el sistema base antes de instalar cualquier paquete.

```bash
zypper refresh
zypper update -y
```

Si se actualizó el kernel, reinicia antes de continuar:

```bash
reboot
```

> Para aplicar solo parches de seguridad en el futuro: `zypper patch`.

---

## 2. Módulo de seguridad: cambiar de SELinux a AppArmor

> **Haz un snapshot en Vultr antes de este paso.** Cambia parámetros de arranque del kernel, y un error aquí puede dejar el servidor sin arrancar. Si prefieres dejar SELinux (el valor por defecto de Leap 16), **salta esta sección** y consulta el **Apéndice A**.

Primero comprueba qué tienes activo:

```bash
getenforce          # "Enforcing" = SELinux activo
cat /proc/cmdline   # busca security=selinux selinux=1 enforcing=1
```

### Paso 1: instalar AppArmor

```bash
zypper in --type pattern apparmor
```

### Paso 2: cambiar el parámetro de arranque

Respalda y edita el archivo de GRUB:

```bash
cp /etc/default/grub /etc/default/grub.bak
nano /etc/default/grub
```

En la línea `GRUB_CMDLINE_LINUX_DEFAULT`, **no reemplaces toda la línea**: cambia solo esto

```text
security=selinux selinux=1 enforcing=1
```

por esto

```text
security=apparmor
```

y deja intacto el resto de la línea (la ruta de la imagen y los demás parámetros son distintos en cada servidor).

### Paso 3: regenerar GRUB y reiniciar

```bash
grub2-mkconfig -o /boot/grub2/grub.cfg
reboot
```

### Paso 4: verificar

```bash
aa-status                         # debe mostrar perfiles cargados
systemctl status apparmor         # activo
getenforce                        # SELinux ya no debe estar activo
cat /proc/cmdline                 # debe incluir security=apparmor
```

Si algo no coincide, revisa que el cambio en `/etc/default/grub` haya quedado bien y vuelve a ejecutar el paso 3. Si el servidor no arranca, restaura el snapshot.

> **Importante:** este procedimiento se basa en la wiki de la comunidad openSUSE para Leap 16. Pruébalo primero en una máquina de prueba o con snapshot antes de usarlo en producción. Si tu instalación no tiene `/etc/default/grub` o la línea no contiene esos parámetros, **detente** y consulta la sección "Switching from SELinux to AppArmor" de la página oficial `SDB:AppArmor` en en.opensuse.org.

---

## 3. Instalación del Stack LAMP

Instalamos Apache, PHP y MariaDB.

```bash
zypper install apache2 apache2-mod_php8 php8 mariadb mariadb-client
```

> **Nota sobre PHP:** en Leap 16.0 el paquete `php8` instala PHP 8.4. Al instalar `php8`, zypper recomienda también paquetes como `postfix` y `perl`. Lee la lista antes de aceptar: `postfix` te sirve si tu aplicación envía correo con `mail()`. Verifica la versión instalada con `php --version`.

> **Seguridad:** verifica que tu PHP sea **8.4.27 o posterior** (o el equivalente corregido de tu rama). En octubre de 2026 se publicaron correcciones críticas para PHP y conviene no tener una versión anterior. Revisa con `rpm -q php8`.

### Habilitar módulos de Apache

```bash
a2enmod php8
a2enmod rewrite
a2enmod ssl
a2enflag SSL
```

> Si `a2enmod php8` responde que el módulo ya está presente, está bien: el paquete ya lo habilitó.

### Arrancar y habilitar los servicios

```bash
systemctl enable --now apache2
systemctl enable --now mariadb
```

---

## 4. Firewall (firewalld)

Leap 16 trae **firewalld activo por defecto**, con la zona `public` permitiendo SSH y Cockpit. No hace falta instalarlo: solo abrir lo que necesitas. Ejecuta cada regla por separado para detectar errores fácilmente.

Primero mira el estado actual:

```bash
firewall-cmd --state
firewall-cmd --list-all
```

Abre HTTP y HTTPS de forma permanente y recarga:

```bash
firewall-cmd --permanent --add-service=http
firewall-cmd --permanent --add-service=https
firewall-cmd --reload
```

Confirma:

```bash
firewall-cmd --list-services
```

Debe aparecer `http`, `https` y `ssh`.

> **Recomendado:** si este servidor no usa Cockpit (el panel web de administración), quítalo para no dejar abierto un servicio innecesario:
>
> ```bash
> firewall-cmd --permanent --remove-service=cockpit
> firewall-cmd --reload
> ```

> **Nota:** firewalld usa **servicios con nombre** (`ssh`, `http`, `https`) en lugar de números de puerto. Son equivalentes a las reglas `22/tcp`, `80/tcp` y `443/tcp` del manual de Debian.

---

## 5. Base de Datos (MariaDB)

### Seguridad inicial
> **Es deseable**, pero si tienes problemas brinca **SOLAMENTE ESTE COMANDO** y hazlo después.

```bash
mariadb-secure-installation
```

### Crear usuario de aplicación

> **Buena práctica:** Nunca uses `root` desde tu aplicación. Crea un usuario dedicado con permisos limitados.

Entra a la consola de MariaDB:

```bash
mariadb -u root -p
```

> Si dejaste la autenticación por socket de `root` (la opción por defecto de `mariadb-secure-installation`), basta con ejecutar `mariadb` como `root`, sin `-p`.

Crea el usuario y asígnale permisos sobre las bases de datos de tu proyecto:

```sql
-- Crear usuario
CREATE USER 'usuario_app'@'localhost' IDENTIFIED BY 'TuContraseñaSegura123!';

-- Crear bases de datos
CREATE DATABASE bd_proyecto_1;
CREATE DATABASE bd_proyecto_2;
CREATE DATABASE bd_proyecto_3;
CREATE DATABASE bd_proyecto_4;
CREATE DATABASE bd_proyecto_5;

-- Otorgar permisos (repite para cada BD que necesite)
GRANT ALL PRIVILEGES ON bd_proyecto_1.* TO 'usuario_app'@'localhost';
GRANT ALL PRIVILEGES ON bd_proyecto_2.* TO 'usuario_app'@'localhost';

-- Aplicar cambios
FLUSH PRIVILEGES;
EXIT;
```

### Desactivar el Modo Estricto (SQL Mode)

Para asegurar compatibilidad con diversos desarrollos, creamos un archivo de configuración propio. En openSUSE, MariaDB lee todos los `.cnf` de `/etc/my.cnf.d/`:

```bash
nano /etc/my.cnf.d/99-sqlmode.cnf
```

Contenido:

```ini
[mysqld]
sql_mode = ""
```

Reinicia el servicio para aplicar cambios y verifica:

```bash
systemctl restart mariadb
mariadb -u root -p -e "SELECT @@sql_mode;"
```

---

## 6. Configurar PHP (Extensiones)

En openSUSE las extensiones son paquetes separados con el patrón `php8-<extensión>`. Instalamos el conjunto completo en un solo comando:

```bash
zypper install php8-mysql php8-curl php8-bcmath php8-mbstring php8-zip php8-gd php8-intl php8-fileinfo php8-dom php8-xmlreader php8-xmlwriter php8-gettext
```

Las cuatro extensiones que **siempre** debes incluir:

- **`php8-curl`**: Indispensable para que el servidor pueda hacer peticiones externas, como verificar licencias o conectar con APIs de pago.
- **`php8-bcmath`**: Maneja aritmética de precisión arbitraria. Sin esto, algunos cálculos financieros pueden dar errores de redondeo. Indispensable en factura electrónica.
- **`php8-xmlreader`, `php8-xmlwriter`, `php8-dom`**: Necesarios para cualquier sistema que use estructuras de datos XML o RSS.
- **`php8-mbstring`**: cadenas multibyte, caracteres especiales en español.

Y una que recomiendo para formularios con subida de archivos:

- **`php8-fileinfo`**: permite validar el tipo **real** de un archivo subido (ver sección 10).

> Si algún paquete no existe con ese nombre, búscalo con `zypper search php8-` e instala el que corresponda. Puedes instalar módulos adicionales en cualquier momento con `zypper install php8-<modulo>`.

Verifica que quedaron cargadas:

```bash
php -m | grep -E "curl|bcmath|mbstring|zip|gd|intl|fileinfo|dom|mysqli|xml"
```

Reinicia Apache para que cargue todo:

```bash
systemctl restart apache2
```

> **mod_php vs PHP-FPM:** este manual usa `mod_php` (Apache ejecuta PHP directamente), que es el camino más corto en openSUSE. Si necesitas PHP-FPM, existe el paquete `php8-fpm`, pero es otra configuración (con `mod_proxy_fcgi`) que este manual no cubre.

---

## 7. Configuración del VirtualHost

En openSUSE no hay `sites-available` ni `a2ensite`: **cada archivo `.conf` dentro de `/etc/apache2/vhosts.d/` se carga automáticamente**.

### Crear el directorio del proyecto

```bash
mkdir -p /srv/www/tu-dominio.com
chown -R wwwrun:www /srv/www/tu-dominio.com
```

> **Recomendación:** Pon algo en `index.html` **antes** de continuar. Algo tan simple como `<h1>Hola!</h1>` sirve. Verifica que ves lo correcto **ahora** y no en dos horas cuando hayas avanzado más.

```bash
echo '<h1>Hola!</h1>' > /srv/www/tu-dominio.com/index.html
```

### Crear el archivo de configuración

```bash
nano /etc/apache2/vhosts.d/tu-dominio.com.conf
```

Pega la siguiente configuración usando tu propia dirección de correo en `ServerAdmin`:

```apache
<VirtualHost *:80>
    ServerName tu-dominio.com
    ServerAlias www.tu-dominio.com
    ServerAdmin tucuenta@gmail.com

    DocumentRoot /srv/www/tu-dominio.com

    <Directory /srv/www/tu-dominio.com>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog /var/log/apache2/tu-dominio.com-error_log
    CustomLog /var/log/apache2/tu-dominio.com-access_log combined
</VirtualHost>
```

> **Nota sobre múltiples dominios:** Si tienes el mismo sitio en `.com` y `.net`, crea un archivo `.conf` separado para cada uno y asegúrate de que los nombres de los logs incluyan la extensión completa (como arriba) para que no se sobreescriban entre sí.

> **Nota:** el primer VirtualHost que Apache carga se vuelve el sitio por defecto para peticiones que no coinciden con ningún dominio. Si ves la página de otro sitio al probar con la IP, es normal.

### Probar y recargar Apache

Ejecuta los comandos **uno por uno** para detectar errores en cada paso:

```bash
apache2ctl configtest
systemctl reload apache2
curl -I http://tu-dominio.com
```

---

## 8. Certificados SSL con Certbot

> **Prerequisito:** Tu dominio debe apuntar a la IP de tu VPS **antes** de ejecutar Certbot, y el puerto 80 debe estar abierto en el firewall (sección 4). Ejecuta cada comando por separado, no en lote.

En Leap 16 los paquetes de Certbot llevan el prefijo de la versión de Python:

```bash
zypper install python313-certbot python313-certbot-apache certbot-systemd-timer
```

> **Si algún nombre no existe**, búscalo con `zypper search certbot`.

### Comprobar que existe el comando `certbot`

Con estos paquetes, el ejecutable puede llamarse con la versión (por ejemplo `certbot-3.13`) y **no existir** como `/usr/bin/certbot`. Esto hace fallar la renovación automática. Verifica:

```bash
ls /usr/bin/certbot*
```

Si no aparece `/usr/bin/certbot`, crea el enlace apuntando al ejecutable que sí existe (cambia el número por el que veas):

```bash
ln -s /usr/bin/certbot-3.13 /usr/bin/certbot
```

### Obtener el certificado

```bash
certbot --apache -d tu-dominio.com -d www.tu-dominio.com
```

> **Si el modo `--apache` falla**, usa el modo `webroot`, que solo obtiene el certificado, y configura el VirtualHost del puerto 443 a mano (con `SSLEngine on`, `SSLCertificateFile` y `SSLCertificateKeyFile` apuntando a `/etc/letsencrypt/live/tu-dominio.com/`):
>
> ```bash
> certbot certonly --webroot -w /srv/www/tu-dominio.com -d tu-dominio.com -d www.tu-dominio.com
> ```

### Verificar la renovación automática

```bash
# Activar el temporizador de renovación
systemctl enable --now certbot-renew.timer

# Verificar que el timer está activo
systemctl status certbot-renew.timer

# Ver próxima ejecución programada
systemctl list-timers | grep certbot

# Probar renovación en seco (sin aplicar cambios)
certbot renew --dry-run
```

---

## 9. Python 3.x y Flask (Entorno Aislado)

Leap 16 trae Python 3.13. Flask **no** está en los repositorios oficiales, así que se instala con `pip` dentro de un entorno virtual, que es lo correcto de todas formas para no interferir con las librerías del sistema.

```bash
zypper install python313 python313-pip

# Crear directorio y entorno virtual
mkdir ~/miproyecto && cd ~/miproyecto
python3 -m venv venv
source venv/bin/activate

# Instalación de Flask
pip install flask
```

> Si `python3 -m venv venv` marca un error de `ensurepip`, instala también `python313-pip-wheel` y vuelve a intentar.

Nota: Para pruebas temporales en tu navegador quizá quieras:

- `firewall-cmd --add-port=5000/tcp` (sin `--permanent`: la regla **desaparece sola** al recargar el firewall o reiniciar)
- Arranca el script: `python app.py` (deja esa terminal corriendo).
- Abre `http://TU_IP:5000`
- Cuando termines: `firewall-cmd --remove-port=5000/tcp`

Esto permite probar Flask rápido.

- **Tip:** Un error común es que tu app no funcione por algún error del script. Hay unos ejemplos de scripts básicos para que los pruebes, en el directorio `python_basico` en este repositorio.
  - `app.py` muestra un texto en azul, por `http://tu-dominio.com:5000`.
  - Prueba por HTTP en `http://<tu-ip>:5000` o `http://<tu-dominio.com>:5000`, sin la letra s.
  - `monitor.py` prueba el modo terminal.
  - Es necesario confiar en ti mismo. Es frecuente que el script esté mal y no tu servidor.
  - Por cierto, aquí hay guías de gunicorn tanto para Apache como para Nginx.

---

## 10. Endurecimiento de uploads (formularios con varios archivos)

Si tus formularios suben cinco o seis archivos a la vez, estas medidas protegen el servidor **sin depender** de SELinux ni de AppArmor.

### 10.1 Límites de PHP

Para subir varios archivos a la vez, la suma de todos debe caber en `post_max_size`. Crea un archivo de ajustes (el directorio `/etc/php8/conf.d/` lo leen todos los modos de PHP):

```bash
nano /etc/php8/conf.d/99-uploads.ini
```

```ini
; Ejemplo: 6 archivos de hasta 5 MB cada uno
upload_max_filesize = 5M
post_max_size = 32M
max_file_uploads = 10
```

```bash
systemctl reload apache2
```

> `post_max_size` siempre debe ser **mayor** que `upload_max_filesize` multiplicado por el número de archivos.

### 10.2 Carpeta de subidas sin ejecución de PHP

Esta es la medida más importante. Agrégala dentro del `<VirtualHost>` de la sección 7:

```apache
    <Directory /srv/www/tu-dominio.com/uploads>
        Options -Indexes -ExecCGI
        AllowOverride None
        Require all granted

        <IfModule mod_php.c>
            php_admin_flag engine off
        </IfModule>

        <FilesMatch "\.(php[0-9]*|phtml|phar)$">
            Require all denied
        </FilesMatch>
    </Directory>
```

```bash
mkdir -p /srv/www/tu-dominio.com/uploads
chown -R wwwrun:www /srv/www/tu-dominio.com/uploads
chmod 775 /srv/www/tu-dominio.com/uploads
apache2ctl configtest && systemctl reload apache2
```

Así, aunque alguien logre subir un `.php` disfrazado, **no se ejecuta**.

### 10.3 Validar el tipo real del archivo y renombrarlo

No confíes en la extensión ni en el tipo que manda el navegador. Revisa el contenido real y guarda con un nombre aleatorio.

Formulario HTML (nota `enctype` y los corchetes en `archivos[]`):

```html
<form method="post" action="subir.php" enctype="multipart/form-data">
    <input type="file" name="archivos[]" multiple>
    <button type="submit">Subir</button>
</form>
```

`subir.php`:

```php
<?php
$permitidos = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'application/pdf' => 'pdf',
];
$destino = '/srv/www/tu-dominio.com/uploads/';
$finfo   = new finfo(FILEINFO_MIME_TYPE);

foreach ($_FILES['archivos']['error'] as $i => $err) {
    if ($err !== UPLOAD_ERR_OK) { continue; }

    $tmp = $_FILES['archivos']['tmp_name'][$i];
    if (!is_uploaded_file($tmp)) { continue; }

    $mime = $finfo->file($tmp);              // tipo REAL, por contenido
    if (!isset($permitidos[$mime])) { continue; }

    $nombre = bin2hex(random_bytes(16)) . '.' . $permitidos[$mime];
    move_uploaded_file($tmp, $destino . $nombre);
}
```

### 10.4 Más medidas

- Guarda los uploads **fuera del `DocumentRoot`** cuando se pueda y entrégalos con un script.
- Mantén el firewall cerrado salvo lo necesario (sección 4).
- Aplica parches con regularidad: `zypper patch`.

---

## 11. Respaldos: Comprimir Directorios (el WinZip de Linux)

En Linux la herramienta estándar para comprimir y empaquetar es `tar` combinada con `gzip`. No necesitas instalar nada extra.

### Comprimir un directorio (crear respaldo)

```bash
# Sintaxis general
tar -czvf nombre-del-respaldo.tar.gz /ruta/al/directorio/

# Ejemplo: respaldar el directorio de tu sitio web
tar -czvf respaldo-sitio-$(date +%Y-%m-%d).tar.gz /srv/www/tu-dominio.com/
```

Las banderas que usamos:

- **`-c`**: Crear un archivo nuevo
- **`-z`**: Comprimir con gzip (equivalente a `.zip`)
- **`-v`**: Verbose: muestra los archivos mientras se procesan
- **`-f`**: Especifica el nombre del archivo de salida

> El truco `$(date +%Y-%m-%d)` añade la fecha automáticamente al nombre, por ejemplo: `respaldo-sitio-2026-12-14.tar.gz`. Muy útil para no sobreescribir respaldos anteriores.

### Descomprimir un respaldo

```bash
# Extraer en el directorio actual
tar -xzvf respaldo-sitio-2026-12-14.tar.gz

# Extraer en un directorio específico
tar -xzvf respaldo-sitio-2026-12-14.tar.gz -C /ruta/destino/
```

> **Si usas SELinux** (Apéndice A): después de restaurar archivos en `/srv/www`, ejecuta `restorecon -Rv /srv/www/tu-dominio.com`.

### Respaldar también la base de datos

Un respaldo completo incluye archivos **y** base de datos. Para MariaDB:

```bash
# Exportar una base de datos a un archivo SQL
mariadb-dump -u root -p bd_proyecto_1 > respaldo-bd-$(date +%Y-%m-%d).sql

# Comprimir el SQL resultante
gzip respaldo-bd-2026-12-14.sql
```

### Ver el contenido de un `.tar.gz` sin extraerlo

```bash
tar -tzvf respaldo-sitio-2026-12-14.tar.gz
```

> **Tip:** Si prefieres una interfaz visual similar a WinZip, puedes instalar `zip` y `unzip` con `zypper install zip unzip`, aunque `tar.gz` es el estándar en servidores Linux y el más eficiente para respaldos.

---

## Apéndice A. Si decides quedarte con SELinux

Si no cambias a AppArmor (sección 2), SELinux seguirá activo en modo `Enforcing`. Estos son los comandos que necesitas.

### A.1 Directorio de subidas (la "tercera orden")

```bash
chown -R wwwrun:www /srv/www/tu-dominio.com/uploads            # 1. dueño
chmod -R 775 /srv/www/tu-dominio.com/uploads                   # 2. permisos Unix
semanage fcontext -a -t httpd_sys_rw_content_t \
  "/srv/www/tu-dominio.com/uploads(/.*)?"                      # 3. contexto (regla permanente)
restorecon -Rv /srv/www/tu-dominio.com/uploads                 #    ...y aplicarlo
```

> Si el comando `semanage` no existe, instala el paquete que lo provee (en openSUSE suele ser parte de `policycoreutils-python-utils`; verifícalo con `zypper search semanage` o `zypper search policycoreutils`).

### A.2 Otras causas frecuentes

- **`mv` conserva el contexto de origen.** Si mueves archivos desde `/home` o `/tmp`, quedan con un contexto que Apache no puede leer. Usa `cp` o corre `restorecon` después.
- **Directorio temporal de PHP.** Si `upload_tmp_dir` apunta a una ruta con contexto raro, el upload falla antes de llegar a tu código.
- **Booleans**, que se activan con `setsebool -P nombre on`:
  - `httpd_can_network_connect`: Flask detrás de proxy o APIs externas.
  - `httpd_can_network_connect_db`: base de datos en otro servidor.
  - `httpd_can_sendmail`: envío de correo desde PHP.
- **Puertos no estándar** (por ejemplo Flask o Gunicorn en el 5000): `semanage port -a -t http_port_t -p tcp 5000`.

### A.3 Diagnóstico sin adivinar

```bash
ls -Zd /ruta/uploads          # ver el contexto actual
ausearch -m avc -ts recent    # ver qué negó SELinux
```

> `setenforce 0` sirve para **confirmar** que el problema es SELinux, pero **no lo dejes así**. Un control de seguridad apagado "porque rompe cosas" es peor que uno bien configurado.

---

## Notas Finales

- Sustituye `tu-dominio.com` y `www.tu-dominio.com` por tu dominio real en **todos** los pasos.
- Sustituye `usuario_app` y `TuContraseñaSegura123!` por credenciales propias y seguras.
- Nunca expongas credenciales de base de datos en repositorios públicos. Usa variables de entorno o archivos `.env` excluidos del control de versiones.

## 🧪 Notas del Autor

Este repositorio es parte de los experimentos documentados en
**[vibecodingmexico.com](https://vibecodingmexico.com)**.

El código aquí publicado fue generado con asistencia de LLMs: se documenta cuál modelo generó qué y en qué fecha, porque eso es parte del experimento. Los modelos cambian. Los resultados de hoy no garantizan los resultados de mañana. Por eso se fecha todo.

Mi nombre es **Alfonso Orozco Aguilar**, mexicano, programador desde 1991.

---

## ⚖️ Licencia

Este repositorio se distribuye bajo licencia **MIT**.

El código es tuyo para usar, copiar, modificar y distribuir.
La única condición es mantener el aviso de copyright en las copias sustanciales.

Para proyectos con requerimientos de licencia distintos,
revisa el repositorio **SnippetsLGPL**.

---

## ✍️ Acerca del Autor
* **Sitio Web:** [vibecodingmexico.com](https://vibecodingmexico.com)
* **Facebook:** [Perfil de Alfonso Orozco Aguilar](https://www.facebook.com/alfonso.orozcoaguilar)
