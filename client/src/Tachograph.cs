using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Web.Script.Serialization;

namespace Ets2Economy
{
    public enum Activity { Rest, Work, Drive }

    /// <summary>Lo que hay que hacer en la próxima parada obligatoria.</summary>
    public enum StopKind { Break, DailyRest, WeeklyRest }

    /// <summary>Tiempos en minutos del juego. Los instantes cuentan desde las 00:00 del primer lunes, como en el SDK.</summary>
    public sealed class TachoStatus
    {
        public int Now;
        public Activity Activity;
        /// <summary>Minutos seguidos con la actividad actual.</summary>
        public int ActivityMin;
        /// <summary>Conducción desde la última pausa completa.</summary>
        public int Continuous;
        /// <summary>Pausa que falta por completar: 45, o 30 si ya se hizo la primera parte de 15.</summary>
        public int BreakNeed = Tachograph.Break;
        public int Day, DayLimit = Tachograph.DayDrive;
        public int Week, Fortnight;
        /// <summary>Veces que aún se puede ampliar el día a 10 h esta semana, y descansos diarios que aún pueden ser de 9 h.</summary>
        public int ExtensionsLeft, ReducedLeft;
        /// <summary>Instante límite para empezar el descanso diario y el semanal.</summary>
        public int DailyRestBy, WeeklyRestBy;
        /// <summary>Lo mínimo que tiene que durar el próximo descanso diario.</summary>
        public int DailyRestNeed;
        /// <summary>Lo que se puede conducir todavía hasta la próxima parada obligatoria (negativo si ya se ha pasado) y cuál es.</summary>
        public int DriveLeft;
        public StopKind Stop;
        public readonly List<TachoFault> Faults = new List<TachoFault>();
    }

    public sealed class TachoFault
    {
        public int At;
        public string Text = "";
    }

    /// <summary>
    /// Tacógrafo según el Reglamento (CE) 561/2006, artículos 6 a 8. Cuenta con el reloj del juego, que corre a la misma escala
    /// que el mapa: una distancia lleva las mismas horas que en la realidad. Guarda la lista de actividades y lo calcula todo
    /// a partir de ella, así que cargar una partida anterior basta con recortar la lista.
    /// No contempla la conducción en equipo, la compensación de los descansos semanales reducidos ni las excepciones del artículo 12.
    /// </summary>
    public sealed class Tachograph
    {
        public const int Break = 45, ContinuousDrive = 270, DayDrive = 540, DayDriveExtended = 600, WeekDrive = 3360, FortnightDrive = 5400;
        private const int DailyRest = 660, DailyRestReduced = 540, WeeklyRest = 2700, WeeklyRestReduced = 1440;
        private const int DayMin = 1440, WeekMin = 7 * DayMin;
        /// <summary>Velocidad media para repartir un hueco en el que el programa estaba cerrado.</summary>
        private const double GapSpeed = 70;

        public sealed class Span
        {
            public int S { get; set; }
            public int E { get; set; }
            public Activity A { get; set; }
        }

        /// <summary>Lo que se guarda en disco.</summary>
        public sealed class Data
        {
            public List<Span> Spans { get; set; } = new List<Span>();
            public int Minute { get; set; } = -1;
            public double Odometer { get; set; }
            public string Truck { get; set; } = "";
        }

        private readonly Data _d;
        private readonly double[] _tally = new double[3];
        private DateTime _lastRead = DateTime.MinValue;
        private int _behind;

        public Tachograph(Data? data = null) { _d = data ?? new Data(); }

        public IReadOnlyList<Span> Spans => _d.Spans;

        // --- Registro

        /// <summary>Apunta una lectura del juego.</summary>
        /// <returns>true si ha pasado al menos un minuto del juego y hay algo nuevo que guardar</returns>
        public bool Record(LiveFrame f, DateTime utcNow)
        {
            double elapsed = (utcNow - _lastRead).TotalSeconds;
            _lastRead = utcNow;
            // En los menús el reloj puede no ser el de la partida
            if (f.Paused || f.GameTime <= 0) return false;
            // Parado con el freno de mano o el motor apagado es pausa; parado sin más (un semáforo, una cola) es otro trabajo
            var now = f.Speed > 1 ? Activity.Drive : f.Parking || !f.Engine ? Activity.Rest : Activity.Work;
            int delta = f.GameTime - _d.Minute;
            if (_d.Minute < 0) { Mark(f); return true; }
            if (delta < 0)
            {
                // Ha cargado una partida anterior: lo posterior no ha pasado. Tres lecturas, por si es un valor suelto mientras carga
                if (++_behind < 3) return false;
                Truncate(f.GameTime);
                Mark(f);
                return true;
            }
            _behind = 0;
            bool running = elapsed >= 0 && elapsed < 5;
            if (running) _tally[(int)now] += elapsed;
            if (delta == 0) return false;

            if (running && delta <= 2 + elapsed * Math.Max(f.Scale, 20) / 60)
            {
                Add(_d.Minute, f.GameTime, (Activity)Array.IndexOf(_tally, _tally.Max()));
            }
            else
            {
                // El reloj ha saltado (dormir, ferry) o el programa ha estado cerrado. Si hay kilómetros, se han conducido, y se
                // apuntan al final para no dar por hecho un descanso posterior.
                double km = f.TruckId == _d.Truck ? f.Odometer - _d.Odometer : 0;
                int drive = km < 1 ? 0 : (int)Math.Min(delta, Math.Ceiling(km / GapSpeed * 60));
                Add(_d.Minute, f.GameTime - drive, Activity.Rest);
                Add(f.GameTime - drive, f.GameTime, Activity.Drive);
            }
            Mark(f);
            Prune();
            return true;
        }

        private void Mark(LiveFrame f)
        {
            _d.Minute = f.GameTime;
            _d.Odometer = f.Odometer;
            _d.Truck = f.TruckId;
            _behind = 0;
            Array.Clear(_tally, 0, _tally.Length);
        }

        public void Add(int start, int end, Activity a)
        {
            if (end <= start) return;
            var s = _d.Spans;
            // Un solo minuto parado entre dos de conducción es conducción, como en un tacógrafo digital
            if (a == Activity.Drive && s.Count > 1 && s[s.Count - 1].E - s[s.Count - 1].S == 1 && s[s.Count - 2].A == Activity.Drive) s[s.Count - 1].A = Activity.Drive;
            if (s.Count > 1 && s[s.Count - 1].A == s[s.Count - 2].A) { s[s.Count - 2].E = s[s.Count - 1].E; s.RemoveAt(s.Count - 1); }
            if (s.Count > 0 && s[s.Count - 1].A == a && s[s.Count - 1].E == start) s[s.Count - 1].E = end;
            else s.Add(new Span { S = start, E = end, A = a });
        }

        private void Truncate(int minute)
        {
            _d.Spans.RemoveAll(s => s.S >= minute);
            if (_d.Spans.Count > 0) _d.Spans[_d.Spans.Count - 1].E = Math.Min(_d.Spans[_d.Spans.Count - 1].E, minute);
        }

        /// <summary>Quita lo de hace más de cuatro semanas, siempre desde un descanso semanal para no falsear las cuentas.</summary>
        private void Prune()
        {
            int i = _d.Spans.FindLastIndex(s => s.A == Activity.Rest && s.E - s.S >= WeeklyRestReduced && s.E < _d.Minute - 4 * WeekMin);
            if (i > 0) _d.Spans.RemoveRange(0, i);
        }

        // --- Cálculo

        public TachoStatus Status()
        {
            var r = new TachoStatus { Now = _d.Spans.Count > 0 ? _d.Spans[_d.Spans.Count - 1].E : Math.Max(0, _d.Minute) };
            var weeks = new Dictionary<int, int>();
            var extended = new Dictionary<int, int>();
            int Get(Dictionary<int, int> d, int k) => d.TryGetValue(k, out int v) ? v : 0;
            int first = _d.Spans.Count > 0 ? _d.Spans[0].S : r.Now;
            int cont = 0, day = 0, dayStart = first, weekStart = first, reduced = 0;
            bool half = false, halfBefore = false, split = false, isExtended = false, lateDay = false, lateWeek = false, weekReduced = false;

            void Fault(int at, string es, string en) => r.Faults.Add(new TachoFault { At = at, Text = T.L(es, en) });
            void NewDay(int at) { day = 0; dayStart = at; split = isExtended = lateDay = false; }

            for (int i = 0; i < _d.Spans.Count; i++)
            {
                var s = _d.Spans[i];
                int len = s.E - s.S;
                bool ongoing = i == _d.Spans.Count - 1;
                if (ongoing) halfBefore = half;
                if (s.A == Activity.Rest)
                {
                    if (len >= Break || half && len >= 30) { cont = 0; half = false; }
                    else if (len >= 15) half = true;

                    if (i == 0) { NewDay(s.E); weekStart = s.E; } // antes de la primera partida se supone descansado
                    else if (len >= WeeklyRestReduced)
                    {
                        bool isReduced = len < WeeklyRest;
                        if (isReduced && weekReduced && !ongoing) Fault(s.E, "Dos descansos semanales reducidos seguidos", "Two reduced weekly rests in a row");
                        if (!ongoing) weekReduced = isReduced;
                        NewDay(s.E);
                        weekStart = s.E;
                        reduced = 0;
                        lateWeek = false;
                    }
                    else if (len >= DailyRestReduced)
                    {
                        if (len < DailyRest && !split && ++reduced > 3 && !ongoing) Fault(s.E, "Más de tres descansos diarios reducidos", "More than three reduced daily rests");
                        NewDay(s.E);
                    }
                    else if (len >= 180) split = true;
                    continue;
                }

                if (s.A == Activity.Drive)
                {
                    if (cont <= ContinuousDrive && cont + len > ContinuousDrive) Fault(s.S + ContinuousDrive - cont, "Más de 4 h 30 al volante sin pausa", "More than 4 h 30 driving without a break");
                    cont += len;
                    // Por minutos: una conducción puede cruzar el límite del día o el cambio de semana, el lunes a las 00:00
                    for (int m = s.S; m < s.E; m++)
                    {
                        int w = m / WeekMin;
                        weeks[w] = Get(weeks, w) + 1;
                        if (weeks[w] == WeekDrive + 1) Fault(m, "Más de 56 h de conducción en la semana", "More than 56 h driving in the week");
                        if (weeks[w] + Get(weeks, w - 1) == FortnightDrive + 1) Fault(m, "Más de 90 h de conducción en dos semanas", "More than 90 h driving in two weeks");
                        if (++day == DayDrive + 1)
                        {
                            isExtended = Get(extended, w) < 2;
                            if (isExtended) extended[w] = Get(extended, w) + 1;
                            else Fault(m, "Más de 9 h de conducción en el día", "More than 9 h driving in the day");
                        }
                        if (isExtended && day == DayDriveExtended + 1) Fault(m, "Más de 10 h de conducción en el día", "More than 10 h driving in the day");
                    }
                }
                int by = dayStart + DayMin - RestNeed(split, reduced);
                if (!lateDay && s.E > by) { lateDay = true; Fault(Math.Max(s.S, by), "Descanso diario fuera de las 24 h", "Daily rest not taken within 24 h"); }
                by = weekStart + 6 * DayMin;
                if (!lateWeek && s.E > by) { lateWeek = true; Fault(Math.Max(s.S, by), "Más de seis días sin descanso semanal", "More than six days without a weekly rest"); }
            }

            if (_d.Spans.Count > 0)
            {
                var last = _d.Spans[_d.Spans.Count - 1];
                r.Activity = last.A;
                r.ActivityMin = last.E - last.S;
            }
            int week = r.Now / WeekMin;
            r.Continuous = cont;
            // Durante la propia pausa, los primeros 15 minutos no convierten en 30 lo que falta: sigue siendo una de 45
            r.BreakNeed = (r.Activity == Activity.Rest ? halfBefore : half) ? 30 : Break;
            r.Day = day;
            r.ExtensionsLeft = Math.Max(0, 2 - Get(extended, week));
            r.DayLimit = day > DayDrive && isExtended ? DayDriveExtended : DayDrive;
            r.Week = Get(weeks, week);
            r.Fortnight = r.Week + Get(weeks, week - 1);
            r.ReducedLeft = Math.Max(0, 3 - reduced);
            r.DailyRestNeed = RestNeed(split, reduced);
            r.DailyRestBy = dayStart + DayMin - r.DailyRestNeed;
            r.WeeklyRestBy = weekStart + 6 * DayMin;

            r.DriveLeft = ContinuousDrive - cont;
            r.Stop = StopKind.Break;
            void Limit(int left, StopKind kind) { if (left <= r.DriveLeft) { r.DriveLeft = left; r.Stop = kind; } }
            Limit(Math.Min(r.DayLimit - day, r.DailyRestBy - r.Now), StopKind.DailyRest);
            Limit(Math.Min(Math.Min(WeekDrive - r.Week, FortnightDrive - r.Fortnight), r.WeeklyRestBy - r.Now), StopKind.WeeklyRest);
            return r;
        }

        private static int RestNeed(bool split, int reduced) => split || reduced < 3 ? DailyRestReduced : DailyRest;

        // --- Disco

        /// <summary>Uno por jugador y partida: al reiniciar la cuenta empieza otro.</summary>
        public static string FileFor(string owner) => Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "ETS2Economy", "tacografo-" + owner + ".json");

        public static Tachograph Load(string file)
        {
            try
            {
                if (File.Exists(file)) return new Tachograph(new JavaScriptSerializer { MaxJsonLength = int.MaxValue }.Deserialize<Data>(File.ReadAllText(file)));
            }
            catch (Exception e) when (e is IOException || e is UnauthorizedAccessException || e is ArgumentException || e is InvalidOperationException) { }
            return new Tachograph();
        }

        public void Save(string file)
        {
            Directory.CreateDirectory(Path.GetDirectoryName(file));
            string tmp = file + ".tmp";
            File.WriteAllText(tmp, new JavaScriptSerializer { MaxJsonLength = int.MaxValue }.Serialize(_d));
            if (File.Exists(file)) File.Replace(tmp, file, null);
            else File.Move(tmp, file);
        }
    }
}
