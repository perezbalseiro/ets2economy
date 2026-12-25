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
        /// <summary>Trabajo (conducción y otros) de la jornada, de la semana y media semanal de hasta 17 semanas completas (0 si no hay ninguna).</summary>
        public int DayWork, WeekWork, AverageWork;
        /// <summary>Se ha trabajado entre las 00:00 y las 04:00: la jornada no puede pasar de 10 h.</summary>
        public bool Night;
        /// <summary>Descanso semanal que falta por compensar y el instante límite de lo más antiguo.</summary>
        public int Owed, OweBy;
        public StopKind Stop;
        public readonly List<TachoFault> Faults = new List<TachoFault>();

        /// <summary>Las de las dos últimas semanas, por orden: es lo que abarca el límite de 90 h.</summary>
        public List<TachoFault> RecentFaults() => Faults.Where(f => f.At > Now - 14 * 1440).OrderBy(f => f.At).ToList();
    }

    public sealed class TachoFault
    {
        public int At;
        /// <summary>Identificador para la web: no cambiarlo una vez publicado.</summary>
        public string Code = "", Es = "", En = "";
        public string Text => T.L(Es, En);
    }

    /// <summary>
    /// Tacógrafo según el Reglamento (CE) 561/2006, artículos 6 a 8. Cuenta con el reloj del juego, que corre a la misma escala
    /// que el mapa: una distancia lleva las mismas horas que en la realidad. Guarda la lista de actividades y lo calcula todo
    /// a partir de ella, así que cargar una partida anterior basta con recortar la lista.
    /// Suma la jornada de la Directiva 2002/15/CE, artículos 4, 5 y 7, donde trabajar es conducir más los otros trabajos.
    /// No contempla la conducción en equipo, las excepciones del artículo 12 ni dónde se pasa el descanso semanal.
    /// </summary>
    public sealed class Tachograph
    {
        public const int Break = 45, ContinuousDrive = 270, DayDrive = 540, DayDriveExtended = 600, WeekDrive = 3360, FortnightDrive = 5400;
        private const int DailyRest = 660, DailyRestReduced = 540, WeeklyRest = 2700, WeeklyRestReduced = 1440;
        public const int WeekWorkMax = 3600, AverageWorkMax = 2880, NightWork = 600, WorkInRow = 360;
        /// <summary>El periodo de referencia de la media de 48 h, cuatro meses.</summary>
        private const int AverageWeeks = 17;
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
            /// <summary>Infracciones ya enviadas a la web ("código@minuto"). Es null en los ficheros de antes de la 0.10.2.</summary>
            public List<string>? Sent { get; set; }
            /// <summary>Trabajo en curso y minuto en que empezó.</summary>
            public string Job { get; set; } = "";
            public int JobStart { get; set; }
        }

        private readonly Data _d;
        private readonly double[] _tally = new double[3];
        private DateTime _lastRead = DateTime.MinValue;
        private int _behind;

        public Tachograph(Data? data = null) { _d = data ?? new Data { Sent = new List<string>() }; }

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
            if (s.Count > 1 && s[s.Count - 1].A == s[s.Count - 2].A && s[s.Count - 1].S == s[s.Count - 2].E) { s[s.Count - 2].E = s[s.Count - 1].E; s.RemoveAt(s.Count - 1); }
            if (s.Count > 0 && s[s.Count - 1].A == a && s[s.Count - 1].E == start) s[s.Count - 1].E = end;
            else s.Add(new Span { S = start, E = end, A = a });
        }

        private void Truncate(int minute)
        {
            _d.Spans.RemoveAll(s => s.S >= minute);
            if (_d.Spans.Count > 0) _d.Spans[_d.Spans.Count - 1].E = Math.Min(_d.Spans[_d.Spans.Count - 1].E, minute);
        }

        /// <summary>Quita lo que ya no entra en la media de la jornada, siempre desde un descanso semanal para no falsear las cuentas.</summary>
        private void Prune()
        {
            int i = _d.Spans.FindLastIndex(s => s.A == Activity.Rest && s.E - s.S >= WeeklyRestReduced && s.E < _d.Minute - (AverageWeeks + 1) * WeekMin);
            if (i > 0) _d.Spans.RemoveRange(0, i);
        }

        // --- Para la web

        /// <summary>Infracciones que aún no se han enviado. Las anteriores a que se enviaran no cuentan: no se sabe de qué viaje son.</summary>
        public List<TachoFault> TakeNewFaults(TachoStatus s)
        {
            static string Id(TachoFault f) => f.Code + "@" + f.At;
            if (_d.Sent == null)
            {
                _d.Sent = s.Faults.Select(Id).ToList();
                return new List<TachoFault>();
            }
            var fresh = s.Faults.Where(f => !_d.Sent.Contains(Id(f))).ToList();
            _d.Sent.AddRange(fresh.Select(Id));
            return fresh;
        }

        /// <summary>Apunta cuándo empieza cada trabajo. El juego repite el mismo al cargar una partida: no cuenta como nuevo.</summary>
        public void JobSeen(LiveJob job, int minute)
        {
            string key = string.Join("|", job.Cargo, job.From, job.To, job.Due, job.Income);
            if (key == _d.Job) return;
            _d.Job = key;
            _d.JobStart = minute;
        }

        /// <summary>Horas del trabajo que termina, o null si no se vio empezar.</summary>
        public (int drive, int work, int rest, int faults)? EndJob(TachoStatus s)
        {
            if (_d.Job == "") return null;
            int Sum(Activity a) => _d.Spans.Where(x => x.A == a).Sum(x => Math.Max(0, x.E - Math.Max(x.S, _d.JobStart)));
            var r = (Sum(Activity.Drive), Sum(Activity.Work), Sum(Activity.Rest), s.Faults.Count(f => f.At >= _d.JobStart));
            _d.Job = "";
            return r;
        }

        // --- Cálculo

        public TachoStatus Status()
        {
            var r = new TachoStatus { Now = _d.Spans.Count > 0 ? _d.Spans[_d.Spans.Count - 1].E : Math.Max(0, _d.Minute) };
            var weeks = new Dictionary<int, int>();
            var extended = new Dictionary<int, int>();
            var work = new Dictionary<int, int>();
            var debts = new List<(int min, int by)>();
            int Get(Dictionary<int, int> d, int k) => d.TryGetValue(k, out int v) ? v : 0;
            int first = _d.Spans.Count > 0 ? _d.Spans[0].S : r.Now;
            int cont = 0, day = 0, dayStart = first, weekStart = first, reduced = 0;
            bool half = false, halfBefore = false, split = false, isExtended = false, lateDay = false, lateWeek = false, weekReduced = false, night = false, nightFault = false;
            int dayWork = 0, inRow = 0, breaks = 0;

            void Fault(int at, string code, string es, string en) => r.Faults.Add(new TachoFault { At = at, Code = code, Es = es, En = en });
            void NewDay(int at) { day = dayWork = breaks = 0; dayStart = at; split = isExtended = lateDay = night = nightFault = false; }
            // La compensación va de una vez y unida a otro descanso de al menos 9 h, o a uno semanal normal
            int PayDebt(int spare)
            {
                if (debts.Count == 0 || spare < debts[0].min) return 0;
                int paid = debts[0].min;
                debts.RemoveAt(0);
                return paid;
            }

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
                    if (len >= 15) inRow = 0;
                    if (len >= DailyRestReduced && i > 0 && breaks < (dayWork > 540 ? 45 : dayWork > WorkInRow ? 30 : 0))
                        Fault(s.S, "short_breaks", dayWork > 540 ? "Menos de 45 min de pausa en más de 9 h de trabajo" : "Menos de 30 min de pausa en más de 6 h de trabajo",
                            dayWork > 540 ? "Less than 45 min of breaks in over 9 h of work" : "Less than 30 min of breaks in over 6 h of work");
                    if (len >= 15) breaks += len;

                    if (i == 0) { NewDay(s.E); weekStart = s.E; } // antes de la primera partida se supone descansado
                    else if (len >= WeeklyRestReduced)
                    {
                        bool isReduced = len < WeeklyRest;
                        if (isReduced && weekReduced && !ongoing) Fault(s.E, "two_reduced_weekly_rests", "Dos descansos semanales reducidos seguidos", "Two reduced weekly rests in a row");
                        if (!ongoing) weekReduced = isReduced;
                        if (isReduced) debts.Add((WeeklyRest - len, ((s.E - 1) / WeekMin + 4) * WeekMin)); // hasta el final de la tercera semana siguiente
                        else for (int spare = len - WeeklyRest, paid; (paid = PayDebt(spare)) > 0;) spare -= paid;
                        NewDay(s.E);
                        weekStart = s.E;
                        reduced = 0;
                        lateWeek = false;
                    }
                    else if (len >= DailyRestReduced)
                    {
                        int rest = len - PayDebt(len - DailyRestReduced);
                        if (rest < DailyRest && !split && ++reduced > 3 && !ongoing) Fault(s.E, "too_many_reduced_rests", "Más de tres descansos diarios reducidos", "More than three reduced daily rests");
                        NewDay(s.E);
                    }
                    else if (len >= 180) split = true;
                    continue;
                }

                if (s.A == Activity.Drive)
                {
                    if (cont <= ContinuousDrive && cont + len > ContinuousDrive) Fault(s.S + ContinuousDrive - cont, "continuous_driving", "Más de 4 h 30 al volante sin pausa", "More than 4 h 30 driving without a break");
                    cont += len;
                    // Por minutos: una conducción puede cruzar el límite del día o el cambio de semana, el lunes a las 00:00
                    for (int m = s.S; m < s.E; m++)
                    {
                        int w = m / WeekMin;
                        weeks[w] = Get(weeks, w) + 1;
                        if (weeks[w] == WeekDrive + 1) Fault(m, "weekly_driving", "Más de 56 h de conducción en la semana", "More than 56 h driving in the week");
                        if (weeks[w] + Get(weeks, w - 1) == FortnightDrive + 1) Fault(m, "fortnight_driving", "Más de 90 h de conducción en dos semanas", "More than 90 h driving in two weeks");
                        if (++day == DayDrive + 1)
                        {
                            isExtended = Get(extended, w) < 2;
                            if (isExtended) extended[w] = Get(extended, w) + 1;
                            else Fault(m, "daily_driving", "Más de 9 h de conducción en el día", "More than 9 h driving in the day");
                        }
                        if (isExtended && day == DayDriveExtended + 1) Fault(m, "daily_driving_extended", "Más de 10 h de conducción en el día", "More than 10 h driving in the day");
                    }
                }
                if (inRow <= WorkInRow && inRow + len > WorkInRow) Fault(s.S + WorkInRow - inRow, "work_without_break", "Más de 6 h de trabajo sin pausa", "More than 6 h of work without a break");
                inRow += len;
                for (int m = s.S; m < s.E; m++)
                {
                    int w = m / WeekMin;
                    work[w] = Get(work, w) + 1;
                    if (work[w] == WeekWorkMax + 1) Fault(m, "weekly_work", "Más de 60 h de trabajo en la semana", "More than 60 h of work in the week");
                    dayWork++;
                    if (m % DayMin < 4 * 60) night = true;
                    if (night && dayWork > NightWork && !nightFault) { nightFault = true; Fault(m, "night_work", "Más de 10 h de trabajo con horario nocturno", "More than 10 h of work including night time"); }
                }
                int by = dayStart + DayMin - RestNeed(split, reduced);
                if (!lateDay && s.E > by) { lateDay = true; Fault(Math.Max(s.S, by), "daily_rest_late", "Descanso diario fuera de las 24 h", "Daily rest not taken within 24 h"); }
                by = weekStart + 6 * DayMin;
                if (!lateWeek && s.E > by) { lateWeek = true; Fault(Math.Max(s.S, by), "weekly_rest_late", "Más de seis días sin descanso semanal", "More than six days without a weekly rest"); }
            }

            if (_d.Spans.Count > 0)
            {
                var last = _d.Spans[_d.Spans.Count - 1];
                r.Activity = last.A;
                r.ActivityMin = last.E - last.S;
            }
            int week = r.Now / WeekMin;
            foreach (var d in debts) if (d.by < r.Now) Fault(d.by, "rest_not_compensated", "Descanso semanal reducido sin compensar a tiempo", "Reduced weekly rest not compensated in time");
            // Lo vencido ya es infracción y no se puede arreglar
            debts.RemoveAll(d => d.by < r.Now);
            r.Owed = debts.Sum(d => d.min);
            r.OweBy = debts.Count > 0 ? debts[0].by : 0;
            r.DayWork = dayWork;
            r.WeekWork = Get(work, week);
            r.Night = night;
            // Semanas completas: la primera empieza a contar en el primer lunes a las 00:00 desde que hay datos
            int from = Math.Max((first + WeekMin - 1) / WeekMin, week - AverageWeeks);
            if (week > from) r.AverageWork = Enumerable.Range(from, week - from).Sum(w => Get(work, w)) / (week - from);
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

            r.DriveLeft = Math.Min(ContinuousDrive - cont, WorkInRow - inRow);
            r.Stop = StopKind.Break;
            void Limit(int left, StopKind kind) { if (left <= r.DriveLeft) { r.DriveLeft = left; r.Stop = kind; } }
            Limit(Math.Min(Math.Min(r.DayLimit - day, r.DailyRestBy - r.Now), night ? NightWork - dayWork : int.MaxValue), StopKind.DailyRest);
            Limit(Math.Min(Math.Min(WeekDrive - r.Week, FortnightDrive - r.Fortnight), Math.Min(WeekWorkMax - r.WeekWork, r.WeeklyRestBy - r.Now)), StopKind.WeeklyRest);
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
