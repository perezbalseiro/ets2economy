using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Text;

namespace Ets2Economy
{
    /// <summary>Dibuja el tracker y el tacógrafo. Todo va en medidas fijas y la ventana aplica la escala.</summary>
    public static class Dashboard
    {
        public static readonly Color Back = Color.FromArgb(15, 26, 32), Accent = Color.FromArgb(255, 193, 7);
        private static readonly Color Panel = Color.FromArgb(23, 37, 45), Track = Color.FromArgb(44, 62, 72), Ink = Color.FromArgb(232, 240, 243),
            Muted = Color.FromArgb(150, 170, 180), Good = Color.FromArgb(90, 200, 130), Bad = Color.FromArgb(240, 110, 100);

        public static readonly Size TrackerSize = new Size(1000, 640), OverlaySize = new Size(370, 168);
        /// <summary>Hueco del botón «Tacógrafo sobre el juego», que es un control de verdad.</summary>
        public static readonly Rectangle OverlayButton = new Rectangle(780, 14, 200, 34);
        /// <summary>Botón del overlay para volver al tracker.</summary>
        public static readonly Rectangle BackButton = new Rectangle(334, 8, 28, 24);

        public static (float scale, float x, float y) Fit(Size window, Size design)
        {
            float s = Math.Min(window.Width / (float)design.Width, window.Height / (float)design.Height);
            return (s, (window.Width - design.Width * s) / 2, (window.Height - design.Height * s) / 2);
        }

        // --- Textos

        public static string Duration(int min)
        {
            int m = Math.Abs(min);
            return (min < 0 ? "-" : "") + (m < 60 ? m + " min" : m / 60 + " h " + (m % 60).ToString("00"));
        }

        private static readonly string[] DaysEs = { "Lun", "Mar", "Mié", "Jue", "Vie", "Sáb", "Dom" }, DaysEn = { "Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun" };

        /// <summary>El primer día del juego es lunes.</summary>
        public static string Clock(long minute, bool day = true)
        {
            int d = (int)(minute / 1440 % 7);
            return (day ? T.L(DaysEs[d], DaysEn[d]) + " " : "") + (minute / 60 % 24).ToString("00") + ":" + (minute % 60).ToString("00");
        }

        private static string StopName(TachoStatus s) => s.Stop == StopKind.Break ? T.L("pausa de ", "break of ") + s.BreakNeed + " min"
            : s.Stop == StopKind.DailyRest ? T.L("descanso diario de ", "daily rest of ") + s.DailyRestNeed / 60 + " h"
            : T.L("descanso semanal", "weekly rest");

        /// <summary>Qué tiene que hacer el conductor ahora.</summary>
        public static (string text, Color color) Advice(TachoStatus s)
        {
            if (s.Activity == Activity.Rest)
            {
                if (s.Stop == StopKind.WeeklyRest && s.DriveLeft <= 0) return (T.L("Descanso semanal ", "Weekly rest ") + Duration(s.ActivityMin) + " / 24 h", Accent);
                if (s.Stop == StopKind.DailyRest && s.DriveLeft <= 0) return (T.L("Descanso ", "Rest ") + Duration(s.ActivityMin) + " / " + s.DailyRestNeed / 60 + " h", Accent);
                if (s.Continuous > 0) return (T.L("Pausa ", "Break ") + s.ActivityMin + " / " + s.BreakNeed + " min", Accent);
                return (T.L("Puedes conducir ", "You can drive ") + Duration(s.DriveLeft), Good);
            }
            if (s.DriveLeft <= 0) return (T.L("Para ya: ", "Stop now: ") + StopName(s), Bad);
            return (T.L("Para en ", "Stop in ") + Duration(s.DriveLeft) + ": " + StopName(s), s.DriveLeft <= 15 ? Bad : s.DriveLeft <= 45 ? Accent : Good);
        }

        private static string ActivityName(Activity a) => a == Activity.Drive ? T.L("Conducción", "Driving") : a == Activity.Work ? T.L("Otros trabajos", "Other work") : T.L("Descanso", "Rest");

        /// <summary>Por qué no hay datos que enseñar, o vacío si los hay.</summary>
        private static string Missing(LiveFrame? f, bool hasProfile, bool otherProfile) =>
            !hasProfile ? T.L("Conecta tu cuenta en el programa para llevar el tacógrafo.", "Connect your account in the app to use the tachograph.")
            : f == null ? T.L("Esperando a ETS2. Ábrelo con «Jugar».", "Waiting for ETS2. Open it with “Play”.")
            : otherProfile ? T.L("Este no es el perfil de la web: no se cuentan las horas.", "This is not the website profile: hours are not counted.") : "";

        // --- Overlay

        public static void DrawOverlay(Graphics g, LiveFrame? f, TachoStatus s, bool hasProfile, bool otherProfile)
        {
            Setup(g);
            var (advice, color) = Advice(s);
            string missing = Missing(f, hasProfile, otherProfile);
            using (var line = new Pen(missing == "" && f != null ? color : Track, 2))
            using (var frame = Round(new RectangleF(1, 1, OverlaySize.Width - 2, OverlaySize.Height - 2), 12)) g.DrawPath(line, frame);
            WindowIcon(g);

            Symbol(g, f == null ? Activity.Rest : s.Activity, 32, 34, 15, f == null ? Muted : Ink);
            Write(g, f == null ? "--" : Math.Round(f.Speed).ToString("0"), 32, true, f != null && Speeding(f) ? Bad : Ink, new RectangleF(56, 10, 76, 46), StringAlignment.Far);
            Write(g, "km/h", 12, false, Muted, new RectangleF(134, 30, 40, 20));
            Write(g, missing != "" ? "" : ActivityName(s.Activity) + " " + Duration(s.ActivityMin), 12, false, Muted, new RectangleF(176, 12, 152, 18), StringAlignment.Far);
            Write(g, f == null ? "" : Clock(f.GameTime), 14, true, Ink, new RectangleF(200, 33, 162, 20), StringAlignment.Far);

            if (missing != "") { Write(g, missing, 14, false, Muted, new RectangleF(16, 66, 338, 60)); return; }

            Write(g, advice, 17, true, color, new RectangleF(14, 58, 344, 26));
            // Descansando, la barra se llena con lo que se lleva de la pausa o del descanso que toca
            bool resting = s.Activity == Activity.Rest, stopDue = s.Stop != StopKind.Break && s.DriveLeft <= 0;
            int need = stopDue ? s.Stop == StopKind.DailyRest ? s.DailyRestNeed : 24 * 60 : s.BreakNeed;
            bool filling = resting && (stopDue || s.Continuous > 0);
            Bar(g, new RectangleF(16, 88, 338, 10), filling ? s.ActivityMin / (float)need : s.Continuous / (float)Tachograph.ContinuousDrive, color);
            Write(g, T.L("Al volante ", "Driving ") + Duration(s.Continuous) + " / 4 h 30", 12, false, Ink, new RectangleF(14, 102, 190, 18));
            int left = filling ? Math.Max(0, need - s.ActivityMin) : s.BreakNeed;
            Write(g, (filling ? T.L("Faltan ", "Left ") : T.L("Pausa ", "Break ")) + Duration(left) + RealTime(f!, left), 12, false, Muted, new RectangleF(170, 102, 186, 18), StringAlignment.Far);
            Write(g, T.L("Hoy ", "Today ") + Duration(s.Day) + " / " + s.DayLimit / 60 + " h", 12, false, Ink, new RectangleF(14, 121, 150, 18));
            Write(g, T.L("Semana ", "Week ") + Duration(s.Week) + " / 56 h", 12, false, Muted, new RectangleF(170, 121, 186, 18), StringAlignment.Far);
            Write(g, T.L("Descanso diario antes del ", "Daily rest before ") + Clock(s.DailyRestBy), 12, false, s.DailyRestBy - s.Now <= 60 ? Bad : Muted, new RectangleF(14, 140, 344, 18));
        }

        /// <summary>Icono de ventana: vuelve al tracker.</summary>
        private static void WindowIcon(Graphics g)
        {
            using var p = new Pen(Muted, 1.6f);
            g.DrawRectangle(p, BackButton.X + 7, BackButton.Y + 5, 14, 11);
            g.DrawLine(p, BackButton.X + 7, BackButton.Y + 8.5f, BackButton.X + 21, BackButton.Y + 8.5f);
        }

        /// <summary>El reloj del juego corre más que el real, y cambia entre carretera y ciudad.</summary>
        private static string RealTime(LiveFrame f, int min)
        {
            if (f.Scale < 1.5) return "";
            double real = min / f.Scale;
            return " (~" + (real < 1 ? Math.Round(real * 60) + " s" : Math.Round(real) + " min") + T.L(" reales)", " real)");
        }

        // --- Tracker

        public static void DrawTracker(Graphics g, LiveFrame? f, TachoStatus s, bool hasProfile, bool otherProfile)
        {
            Setup(g);
            Write(g, f == null ? "ETS2 Economy" : f.Truck == "" ? "Euro Truck Simulator 2" : f.Truck, 22, true, Ink, new RectangleF(20, 14, 470, 34));
            if (f != null && f.GameTime > 0) Write(g, Clock(f.GameTime) + (f.Paused ? T.L("  (en pausa)", "  (paused)") : ""), 22, true, Accent, new RectangleF(500, 14, 270, 34), StringAlignment.Far);

            Driving(g, new RectangleF(20, 62, 310, 300), f);
            Job(g, new RectangleF(345, 62, 635, 300), f);
            Tacho(g, new RectangleF(20, 377, 960, 243), f, s, Missing(f, hasProfile, otherProfile));
        }

        private static bool Speeding(LiveFrame f) => f.Limit > 1 && f.Speed > f.Limit + 3;

        private static void Driving(Graphics g, RectangleF r, LiveFrame? f)
        {
            Card(g, r);
            float x = r.X + 16, y = r.Y;
            Write(g, f == null ? "--" : Math.Round(f.Speed).ToString("0"), 84, true, f != null && Speeding(f) ? Bad : Ink, new RectangleF(r.X + 4, y + 4, 176, 108), StringAlignment.Far);
            Write(g, "km/h", 18, false, Muted, new RectangleF(r.X + 182, y + 72, 60, 26));
            if (f == null) return;
            if (f.Limit > 1)
            {
                // Señal de límite de velocidad
                using var white = new SolidBrush(Color.White);
                using var red = new Pen(Color.FromArgb(214, 40, 40), 6);
                g.FillEllipse(white, r.Right - 72, y + 16, 54, 54);
                g.DrawEllipse(red, r.Right - 69, y + 19, 48, 48);
                Write(g, Math.Round(f.Limit).ToString("0"), 19, true, Color.Black, new RectangleF(r.Right - 75, y + 23, 60, 40), StringAlignment.Center);
            }
            string gear = f.Gear == 0 ? "N" : f.Gear < 0 ? "R" + -f.Gear : f.Gear.ToString();
            Pair(g, x, y + 118, 86, T.L("Marcha", "Gear"), gear, Ink);
            Pair(g, x + 86, y + 118, 100, "RPM", f.Rpm.ToString("0"), Ink);
            Pair(g, x + 180, y + 118, 104, T.L("Crucero", "Cruise"), f.Cruise > 1 ? f.Cruise.ToString("0") + " km/h" : "-", f.Cruise > 1 ? Good : Ink);
            Bar(g, new RectangleF(x, y + 172, r.Width - 32, 6), f.RpmLimit > 0 ? (float)(f.Rpm / f.RpmLimit) : 0, Muted);

            Write(g, T.L("Combustible", "Fuel"), 13, false, Muted, new RectangleF(x - 2, y + 188, 120, 20));
            Write(g, $"{f.Fuel:0} l, {f.FuelRange:0} km", 14, true, f.FuelWarning ? Bad : Ink, new RectangleF(x + 100, y + 187, r.Width - 130, 20), StringAlignment.Far);
            Bar(g, new RectangleF(x, y + 211, r.Width - 32, 8), f.FuelCapacity > 0 ? (float)(f.Fuel / f.FuelCapacity) : 0, f.FuelWarning ? Bad : Accent);

            Pair(g, x, y + 236, 140, T.L("Daños del camión", "Truck damage"), Percent(f.TruckDamage), Damage(f.TruckDamage));
            Pair(g, x + 150, y + 236, 136, T.L("Cuentakilómetros", "Odometer"), f.Odometer.ToString("N0") + " km", Ink);
        }

        private static string Percent(double v) => (v * 100).ToString(v > 0 && v < 0.1 ? "0.0" : "0") + " %";
        private static Color Damage(double v) => v >= 0.1 ? Bad : v >= 0.03 ? Accent : Good;

        private static void Job(Graphics g, RectangleF r, LiveFrame? f)
        {
            Card(g, r);
            float x = r.X + 18, y = r.Y, w = r.Width - 36;
            var j = f?.Job;
            if (f == null || j == null)
            {
                Write(g, f == null ? T.L("ETS2 no está abierto", "ETS2 is not open") : T.L("Sin trabajo activo", "No active job"), 24, true, Ink, new RectangleF(x, y + 16, w, 36));
                Write(g, f == null ? T.L("Ábrelo con «Jugar» y aquí verás el viaje en directo.", "Open it with “Play” to see your trip live here.")
                    : T.L("Cuando aceptes un trabajo, aquí verás la carga, la ruta y el plazo.", "When you accept a job, the cargo, route and deadline show up here."), 15, false, Muted, new RectangleF(x, y + 56, w, 50));
                if (f != null && f.NavKm > 0.1) Route(g, x, y + 130, w, f, null);
                return;
            }
            Write(g, j.Cargo, 24, true, Ink, new RectangleF(x - 2, y + 12, w - 120, 36));
            if (j.MassKg > 0) Write(g, (j.MassKg / 1000).ToString("0.0") + " t", 20, true, Accent, new RectangleF(x + w - 120, y + 15, 120, 30), StringAlignment.Far);
            City(g, x, y + 56, w / 2 - 20, T.L("Desde", "From"), j.From, j.FromCompany);
            City(g, x + w / 2 + 10, y + 56, w / 2 - 10, T.L("Hasta", "To"), j.To, j.ToCompany);
            Route(g, x, y + 130, w, f, j);
        }

        private static void City(Graphics g, float x, float y, float w, string label, string city, string company)
        {
            Write(g, label, 13, false, Muted, new RectangleF(x - 2, y, w, 18));
            Write(g, city, 20, true, Ink, new RectangleF(x - 2, y + 16, w, 28));
            Write(g, company, 14, false, Muted, new RectangleF(x - 2, y + 43, w, 20));
        }

        private static void Route(Graphics g, float x, float y, float w, LiveFrame f, LiveJob? j)
        {
            // Sin ruta en el GPS el juego da 0
            bool route = f.NavKm > 0.1;
            float done = j != null && j.PlannedKm > 0 && route ? (float)(1 - f.NavKm / j.PlannedKm) : 0;
            if (j != null) Bar(g, new RectangleF(x, y, w, 10), done, Good);
            float c = w / 3;
            Pair(g, x, y + 20, c, T.L("Quedan", "Remaining"), route ? Km(f.NavKm) : "-", Ink, 22);
            Pair(g, x + c, y + 20, c, T.L("Tiempo de ruta", "Route time"), route ? Duration((int)f.NavMin) : "-", Ink, 22);
            Pair(g, x + 2 * c, y + 20, c, T.L("Llegada", "Arrival"), route ? Clock(f.GameTime + (long)f.NavMin) : "-", Ink, 22);
            if (j == null) return;
            // Vencido el plazo, "delivery.time" queda atrás; un valor absurdo significa que el trabajo no tiene plazo
            long left = j.Due - f.GameTime;
            bool hasDue = j.Due > 0 && left < 60 * 24 * 60;
            var tight = left < 0 || route && left < f.NavMin ? Bad : route && left < f.NavMin + 60 ? Accent : Ink;
            Pair(g, x, y + 92, c, T.L("Entregar antes del", "Deliver before"), hasDue ? Clock(j.Due) : T.L("Sin plazo", "No deadline"), hasDue ? tight : Ink, 22);
            Pair(g, x + c, y + 92, c, T.L("Margen", "Time left"), hasDue ? Duration((int)left) : "-", hasDue ? tight : Ink, 22);
            Pair(g, x + 2 * c, y + 92, c, T.L("Daños de la carga", "Cargo damage"), Percent(f.CargoDamage), Damage(f.CargoDamage), 22);
            Write(g, T.L("Distancia total ", "Total distance ") + Km(j.PlannedKm) + (j.Income > 0 ? T.L(", pago en el juego ", ", in-game pay ") + j.Income.ToString("N0") + " €" : ""), 13, false, Muted, new RectangleF(x - 2, y + 144, w, 20));
        }

        private static string Km(double km) => km < 10 ? km.ToString("0.0") + " km" : km.ToString("N0") + " km";

        private static void Tacho(Graphics g, RectangleF r, LiveFrame? f, TachoStatus s, string missing)
        {
            Card(g, r);
            float x = r.X + 18, y = r.Y;
            Symbol(g, s.Activity, x + 18, y + 34, 17, Ink);
            Write(g, T.L("Tacógrafo", "Tachograph"), 13, false, Muted, new RectangleF(x + 48, y + 10, 200, 20));
            Write(g, ActivityName(s.Activity) + " " + Duration(s.ActivityMin), 18, true, Ink, new RectangleF(x + 48, y + 28, 260, 28));
            var (advice, color) = Advice(s);
            if (missing != "") Write(g, missing, 16, false, Muted, new RectangleF(x + 320, y + 10, 604, 48), StringAlignment.Far);
            else Write(g, advice, 24, true, color, new RectangleF(x + 310, y + 14, 616, 40), StringAlignment.Far);

            float w = (r.Width - 36 - 48) / 4;
            bool empty = s.Now == 0; // aún no se ha jugado
            Meter(g, x, y + 74, w, T.L("Al volante sin pausa", "Driving without a break"), s.Continuous, Tachograph.ContinuousDrive);
            Meter(g, x + (w + 16), y + 74, w, T.L("Conducción de hoy", "Driving today"), s.Day, s.DayLimit);
            Meter(g, x + 2 * (w + 16), y + 74, w, T.L("Esta semana", "This week"), s.Week, Tachograph.WeekDrive);
            Meter(g, x + 3 * (w + 16), y + 74, w, T.L("Dos semanas", "Two weeks"), s.Fortnight, Tachograph.FortnightDrive);

            Pair(g, x, y + 146, w, T.L("Próxima pausa", "Next break"), s.BreakNeed + " min" + (f == null ? "" : RealTime(f, s.BreakNeed)), Ink, 15);
            Pair(g, x + (w + 16), y + 146, w, T.L("Descanso diario antes del", "Daily rest before"), empty ? "-" : Clock(s.DailyRestBy) + T.L(", mín. ", ", min. ") + s.DailyRestNeed / 60 + " h", !empty && s.Activity != Activity.Rest && s.DailyRestBy - s.Now <= 60 ? Bad : Ink, 15);
            Pair(g, x + 2 * (w + 16), y + 146, w, T.L("Descanso semanal antes del", "Weekly rest before"), empty ? "-" : Clock(s.WeeklyRestBy), !empty && s.WeeklyRestBy - s.Now <= 720 ? Bad : Ink, 15);
            Pair(g, x + 3 * (w + 16), y + 146, w, T.L("Días de 10 h / descansos de 9 h", "10 h days / 9 h rests"), T.L("quedan ", "left: ") + s.ExtensionsLeft + " / " + s.ReducedLeft, Ink, 15);

            if (empty) return;
            // Solo las de las dos últimas semanas, que es lo que comprueba la bisemanal
            int faults = 0;
            TachoFault? last = null;
            foreach (var v in s.Faults) if (v.At > s.Now - 2 * 7 * 1440) { faults++; if (last == null || v.At >= last.At) last = v; }
            Write(g, last == null ? T.L("Sin infracciones en las dos últimas semanas", "No infringements in the last two weeks")
                : T.L($"Infracciones en dos semanas: {faults}. Última, {Clock(last.At)}: ", $"Infringements in two weeks: {faults}. Last, {Clock(last.At)}: ") + last.Text, 14, false, last == null ? Good : Bad, new RectangleF(x - 2, y + 208, r.Width - 36, 22));
        }

        private static void Meter(Graphics g, float x, float y, float w, string label, int value, int limit)
        {
            float part = value / (float)limit;
            Write(g, label, 13, false, Muted, new RectangleF(x - 2, y, w, 20));
            Write(g, Duration(value) + " / " + (limit % 60 == 0 ? limit / 60 + " h" : Duration(limit)), 16, true, Ink, new RectangleF(x - 2, y + 18, w, 26));
            Bar(g, new RectangleF(x, y + 47, w, 9), part, part >= 0.95f ? Bad : part >= 0.8f ? Accent : Good);
        }

        // --- Piezas

        private static void Setup(Graphics g)
        {
            g.SmoothingMode = SmoothingMode.AntiAlias;
            g.TextRenderingHint = TextRenderingHint.AntiAliasGridFit;
        }

        public static GraphicsPath Round(RectangleF r, float radius)
        {
            float d = radius * 2;
            var p = new GraphicsPath();
            p.AddArc(r.X, r.Y, d, d, 180, 90);
            p.AddArc(r.Right - d, r.Y, d, d, 270, 90);
            p.AddArc(r.Right - d, r.Bottom - d, d, d, 0, 90);
            p.AddArc(r.X, r.Bottom - d, d, d, 90, 90);
            p.CloseFigure();
            return p;
        }

        private static void Card(Graphics g, RectangleF r)
        {
            using var b = new SolidBrush(Panel);
            using var p = Round(r, 10);
            g.FillPath(b, p);
        }

        private static void Bar(Graphics g, RectangleF r, float part, Color color)
        {
            using (var b = new SolidBrush(Track)) using (var p = Round(r, r.Height / 2)) g.FillPath(b, p);
            float w = r.Width * Math.Min(1, Math.Max(0, part));
            if (w < r.Height) return;
            using (var b = new SolidBrush(color)) using (var p = Round(new RectangleF(r.X, r.Y, w, r.Height), r.Height / 2)) g.FillPath(b, p);
        }

        private static void Pair(Graphics g, float x, float y, float w, string label, string value, Color color, float size = 18)
        {
            Write(g, label, 13, false, Muted, new RectangleF(x - 2, y, w, 20));
            Write(g, value, size, true, color, new RectangleF(x - 2, y + 19, w, size * 1.6f));
        }

        private static void Write(Graphics g, string text, float px, bool bold, Color color, RectangleF r, StringAlignment align = StringAlignment.Near)
        {
            using var font = new Font(bold ? "Segoe UI Semibold" : "Segoe UI", px, GraphicsUnit.Pixel);
            using var brush = new SolidBrush(color);
            bool wraps = r.Height > px * 2.6f;
            using var f = new StringFormat(wraps ? 0 : StringFormatFlags.NoWrap) { Alignment = align, LineAlignment = wraps ? StringAlignment.Near : StringAlignment.Center, Trimming = StringTrimming.EllipsisCharacter };
            g.DrawString(text, font, brush, r, f);
        }

        /// <summary>Los símbolos del tacógrafo: volante, cama y martillos cruzados.</summary>
        private static void Symbol(Graphics g, Activity a, float cx, float cy, float r, Color color)
        {
            using var p = new Pen(color, r / 6) { StartCap = LineCap.Round, EndCap = LineCap.Round };
            using var b = new SolidBrush(color);
            if (a == Activity.Drive)
            {
                g.DrawEllipse(p, cx - r, cy - r, 2 * r, 2 * r);
                g.FillEllipse(b, cx - r / 4, cy - r / 4, r / 2, r / 2);
                g.DrawLine(p, cx - r, cy, cx + r, cy);
                g.DrawLine(p, cx, cy, cx, cy + r);
            }
            else if (a == Activity.Rest)
            {
                g.DrawLine(p, cx - r, cy - r * 0.7f, cx - r, cy + r * 0.7f);
                g.DrawLine(p, cx - r, cy + r * 0.25f, cx + r, cy + r * 0.25f);
                g.DrawLine(p, cx + r, cy + r * 0.25f, cx + r, cy + r * 0.7f);
                g.FillEllipse(b, cx - r * 0.8f, cy - r * 0.35f, r / 2, r / 2);
                g.DrawLine(p, cx - r * 0.1f, cy - r * 0.05f, cx + r, cy - r * 0.05f);
            }
            else
            {
                foreach (int side in new[] { -1, 1 })
                {
                    g.DrawLine(p, cx - side * r * 0.8f, cy + r * 0.8f, cx + side * r * 0.6f, cy - r * 0.6f);
                    using var head = new Pen(color, r / 2.6f);
                    g.DrawLine(head, cx + side * r * 0.25f, cy - r * 0.95f, cx + side * r * 0.95f, cy - r * 0.25f);
                }
            }
        }
    }
}
