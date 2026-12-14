# Plugin de telemetría — pendiente

Para el prototipo se propone usar un plugin abierto ya probado que publica la telemetría del SDK de SCS en memoria compartida (por ejemplo [scs-sdk-plugin](https://github.com/RenCloud/scs-sdk-plugin), revisar su licencia) y que el cliente C# la lea. Más adelante se puede sustituir por un plugin propio en C++.

Eventos de juego que interesan: trabajo entregado o cancelado, multa, peaje, ferry, tren y repostaje pagado.
