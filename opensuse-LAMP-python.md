# 🧭 Manual openSUSE Leap 16: por qué openSUSE y por qué hablamos de "contextos"

**Plataforma base:** Vultr VPS, openSUSE Leap 16 (x86_64)
**Vigencia:** escrito el 14 de diciembre de 2026. Con el tiempo puede quedar desfasado.

Esta sección va **antes** de las premisas e instalación. Explica por qué este manual usa openSUSE en lugar de Debian y qué es un "contexto" de SELinux, que es lo que más confunde a quien viene de Debian.

---

## ¿Por qué openSUSE si normalmente recomiendo Debian?

En mis manuales y en mi práctica recomiendo **Debian**: es estable, predecible y sin sorpresas. Este manual es la excepción.

Aquí se usa **openSUSE Leap 16 (x86_64) en Vultr** por una **necesidad de la operación**: ya existen servidores con versiones anteriores de openSUSE y el equipo que los mantiene los conoce. Mantener la misma familia de distribución reduce errores y curva de aprendizaje.

> **Regla práctica:** el mejor sistema operativo para un servidor es el que tu equipo sabe operar sin romperlo. Si empiezas de cero, usa Debian. Si ya tienes una flota openSUSE, sigue en openSUSE.

---

## Lo que cambia respecto al manual de Debian

| Tema | Debian 13 | openSUSE Leap 16 |
|---|---|---|
| Paquetes | `apt` (`.deb`) | `zypper` (`.rpm`) |
| Usuario de Apache | `www-data` | `wwwrun` (grupo `www`) |
| Raíz web | `/var/www/html` | `/srv/www/htdocs` |
| Vhosts | `sites-available` + `a2ensite` | `/etc/apache2/vhosts.d/` |
| Firewall | `ufw` | `firewalld` |
| Seguridad (MAC) | AppArmor (opcional) | **SELinux por defecto**; AppArmor opcional |

---

## ¿Qué es un "contexto" y por qué importa con los uploads?

En Linux normal, un archivo tiene dueño, grupo y permisos (`chown`, `chmod`). **SELinux agrega una etiqueta más a cada archivo y a cada proceso: el contexto.** Apache corre con su propia etiqueta y solo puede tocar los archivos cuya etiqueta se lo permita, aunque los permisos Unix digan que sí.

Por eso, con SELinux, un directorio de subidas necesita **tres órdenes** y no dos:

```bash
chown -R wwwrun:www /srv/www/htdocs/sitio/uploads            # 1. dueño
chmod -R 775 /srv/www/htdocs/sitio/uploads                   # 2. permisos Unix
semanage fcontext -a -t httpd_sys_rw_content_t \
  "/srv/www/htdocs/sitio/uploads(/.*)?"                      # 3. contexto (regla permanente)
restorecon -Rv /srv/www/htdocs/sitio/uploads                 #    ...y aplicarlo
```

Dos ideas que quitan el miedo:

- **Se hace una vez por directorio, no por archivo.** Los archivos que PHP cree dentro heredan el contexto solos. Subir cinco o seis archivos varias veces al día no agrega trabajo.
- **El problema real aparece al mover o restaurar archivos por fuera de PHP**, porque `mv` conserva la etiqueta de origen. Después de eso, corre `restorecon`.

Para diagnosticar sin adivinar:

```bash
ls -Zd /ruta/uploads            # ver el contexto actual
ausearch -m avc -ts recent      # ver qué bloqueó SELinux
```

> `setenforce 0` sirve para confirmar que el problema es SELinux, pero **no lo dejes así**.

---

## ¿Por qué este manual usa AppArmor?

En Leap 16 SELinux es el valor por defecto en instalaciones nuevas, pero el sistema se puede configurar con AppArmor. Las versiones anteriores de openSUSE de esta operación usan AppArmor, y el equipo de soporte conoce ese modelo.

Pasar las máquinas nuevas a SELinux significaría enseñar un modelo distinto y arriesgar que, ante un bloqueo que no saben diagnosticar, alguien termine apagando la protección con `setenforce 0`. **Un control de seguridad que el equipo no sabe operar acaba desactivado**, y eso es peor que uno más simple bien mantenido.

Por eso el manual:

1. **Deja AppArmor como camino principal**, para que las máquinas nuevas se parezcan a las existentes.
2. **Incluye el paso de cambio desde SELinux** justo después de instalar el sistema, antes de montar nada. En resumen: se instala el patrón de AppArmor con `zypper`, se reinicia y se verifica con `aa-status` y `getenforce`.
3. **Documenta SELinux en un apéndice**, con los comandos de contexto de arriba, por si quien lo use prefiere dejar el valor por defecto.

> **Compensación:** AppArmor es más simple, pero en Apache protege menos que SELinux. Por eso el manual agrega al final una sección de **endurecimiento de uploads**: sin ejecución de PHP en la carpeta de subidas, validación del tipo real de archivo y firewall cerrado.

---

## 🧪 Notas del Autor

Este repositorio es parte de los experimentos documentados en
**[vibecodingmexico.com](https://vibecodingmexico.com)**.

El código aquí publicado fue generado con asistencia de LLMs: se documenta cuál modelo generó qué y en qué fecha, porque eso es parte del experimento. Los modelos cambian. Los resultados de hoy no garantizan los resultados de mañana. Por eso se fecha todo.

Mi nombre es **Alfonso Orozco Aguilar**, mexicano, programador desde 1991.

---

## ⚖️ Licencia

Este repositorio se distribuye bajo licencia **MIT**.
