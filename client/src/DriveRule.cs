using System;
using System.Collections.Generic;

namespace Ets2Economy
{
    /// <summary>Para qué deja la web estar en ETS2.</summary>
    public sealed class Permit
    {
        /// <summary>Le falta la entrega con la que ETS2 obliga a empezar.</summary>
        public bool Intro;
        /// <summary>Trabajo aceptado en la web, con los identificadores del juego: carga, origen y destino. Vacío si no hay.</summary>
        public string Cargo = "", From = "", To = "";
        /// <summary>Destino de un viaje sin carga que la web ha autorizado (ir a por un vehículo). Vacío si no hay.</summary>
        public string EmptyTo = "";

        public bool HasJob => Cargo != "";
        /// <summary>Hay algo que conducir.</summary>
        public bool Any => Intro || HasJob || EmptyTo != "";

        public bool Matches(LiveJob j) => HasJob && j.CargoId == Cargo && j.FromId == From && j.ToId == To;

        /// <param name="me">Respuesta de /api/v1/me.</param>
        public static Permit Read(Dictionary<string, object> me)
        {
            static Dictionary<string, object>? Part(Dictionary<string, object> d, string k) => d.TryGetValue(k, out var v) ? v as Dictionary<string, object> : null;
            var p = new Permit { Intro = me.TryGetValue("intro", out var i) && i is true };
            if (Part(me, "job") is { } job)
            {
                p.Cargo = Convert.ToString(job["cargo_id"]);
                p.From = Convert.ToString(job["from_id"]);
                p.To = Convert.ToString(job["to_id"]);
            }
            if (Part(me, "empty_trip") is { } trip) p.EmptyTo = T.L(Convert.ToString(trip["to"]), Convert.ToString(trip["to_en"]));
            return p;
        }
    }

    public enum Rule
    {
        /// <summary>Está haciendo lo que ha elegido en la web, o todavía puede empezarlo.</summary>
        Fine,
        /// <summary>Conduce sin haber cogido el trabajo que aceptó.</summary>
        TakeJob,
        /// <summary>Ha cogido un trabajo que no es el de la web.</summary>
        WrongJob,
        /// <summary>No tiene nada que conducir.</summary>
        Nothing,
        /// <summary>Acaba de entregar.</summary>
        Delivered,
        /// <summary>La web ha dado por terminado el viaje sin carga.</summary>
        Arrived,
    }

    /// <summary>A ETS2 solo se entra para conducir lo que se ha elegido en la web: decide cuándo sobra tenerlo abierto.</summary>
    public sealed class DriveRule
    {
        /// <summary>Tiempo real al volante sin el trabajo de la web antes de cerrar el juego: da para leer el aviso y corregirlo.</summary>
        public static readonly TimeSpan Limit = TimeSpan.FromMinutes(2);

        private string _session = "";
        private int _deliveries;
        private bool _delivered, _empty; // _empty: estaba haciendo un viaje sin carga
        private DateTime _last;
        private TimeSpan _astray;

        public Rule Now { get; private set; }

        /// <summary>Hay que cerrar ETS2 en cuanto la partida esté guardada.</summary>
        public bool Leave => Now == Rule.Delivered || Now == Rule.Arrived || Now == Rule.Nothing || Astray;

        /// <summary>Lleva demasiado conduciendo por su cuenta: se cierra sin esperar a que pare.</summary>
        public bool Astray => _astray >= Limit;

        /// <summary>Se llama cada segundo.</summary>
        /// <param name="frame">Estado del juego; null si no está abierto con la partida de la web.</param>
        public void Step(LiveFrame? frame, Permit permit, DateTime now)
        {
            var passed = now - _last;
            _last = now;
            // En el menú principal todavía no hay partida cargada
            if (frame == null || frame.GameTime == 0 && frame.Job == null)
            {
                if (frame == null) { _session = ""; _delivered = _empty = false; }
                _astray = TimeSpan.Zero;
                Now = Rule.Fine;
                return;
            }
            if (frame.Session == _session && frame.Deliveries > _deliveries) _delivered = true;
            else if (frame.Session != _session) _delivered = _empty = false;
            _session = frame.Session;
            _deliveries = frame.Deliveries;

            if (permit.Any) _empty = permit.EmptyTo != "";

            // Tras entregar, el juego puede tardar un momento en retirar el trabajo
            if (_delivered) Now = Rule.Delivered;
            else if (permit.Intro) Now = Rule.Fine;
            else if (frame.Job != null) Now = permit.Matches(frame.Job) ? Rule.Fine : Rule.WrongJob;
            else if (permit.EmptyTo != "") Now = Rule.Fine;
            else if (permit.HasJob) Now = frame.Speed > 5 || _astray > TimeSpan.Zero ? Rule.TakeJob : Rule.Fine;
            else Now = _empty ? Rule.Arrived : Rule.Nothing;

            if (Now == Rule.Fine || Now == Rule.Delivered) _astray = TimeSpan.Zero;
            else if (!frame.Paused && frame.Speed > 5 && passed > TimeSpan.Zero && passed < TimeSpan.FromSeconds(10)) _astray += passed;
        }
    }
}
