using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Drawing2D;

namespace Ets2Economy
{
    /// <summary>
    /// El tacógrafo como aparato de cabina: carcasa de radio, pantalla de matriz de puntos de dos líneas por 16 caracteres,
    /// teclas, ranuras de tarjeta e impresora. Diseño propio, sin marcas de fabricantes.
    /// </summary>
    public static class TachoDevice
    {
        public enum Key { None, Back, Up, Down, Ok }

        public static readonly Size Size = new Size(500, 166);
        public const int Screens = 8, Columns = 16;
        private const float Dot = 3; // un punto de la pantalla; cada carácter ocupa 6 x 8
        private static readonly RectangleF Lcd = new RectangleF(22, 24, 304, 66);

        // Pictogramas de la pantalla
        private const char Wheel = '\u0001', Bed = '\u0002', Hammers = '\u0003', Until = '\u0004';

        private static readonly Dictionary<Key, RectangleF> Keys = new Dictionary<Key, RectangleF>
        {
            [Key.Back] = new RectangleF(22, 100, 70, 20), [Key.Up] = new RectangleF(100, 100, 70, 20),
            [Key.Down] = new RectangleF(178, 100, 70, 20), [Key.Ok] = new RectangleF(256, 100, 70, 20),
        };

        public static Key KeyAt(PointF p)
        {
            foreach (var k in Keys) if (k.Value.Contains(p)) return k.Key;
            return Key.None;
        }

        // --- Contenido

        /// <summary>Tranquilo, a 15 minutos o menos del límite, o límite pasado.</summary>
        public static int Level(TachoStatus s) => s.Activity == Activity.Rest || s.DriveLeft > 15 ? 0 : s.DriveLeft > 0 ? 1 : 2;

        /// <summary>Las dos líneas que se ven.</summary>
        /// <param name="alternate">Con un aviso activo, la pantalla principal alterna las cifras y el texto.</param>
        public static (string top, string bottom) Lines(int screen, bool alternate, LiveFrame? f, TachoStatus s, bool hasProfile, bool otherProfile)
        {
            if (!hasProfile) return (T.L("Conecta tu", "Connect your"), T.L("cuenta", "account"));
            if (f == null) return (T.L("Esperando a ETS2", "Waiting for ETS2"), T.L("Pulsa Jugar", "Press Play"));
            if (otherProfile) return (T.L("Otro perfil: no", "Other profile:"), T.L("se cuentan horas", "hours not kept"));
            string speed = Math.Round(f.Speed).ToString("0") + "km/h";
            switch (screen)
            {
                case 1: return (Row(Dashboard.Clock(f.GameTime, false) + " " + Sign(s.Activity), speed), Row(Sign(s.Activity).ToString(), Fixed(f.Odometer) + "km"));
                case 2: return (Row(T.L("Hoy", "Today"), Hm(s.Day) + "/" + (s.DayLimit / 60).ToString("00") + "h"), Row(T.L("Semana", "Week"), Hm(s.Week) + "/56h"));
                case 3: return (Row(T.L("2 sem", "2 wks"), Hm(s.Fortnight) + "/90h"), Row(Bed + T.L(" máx", " max"), Dashboard.Clock(s.DailyRestBy)));
                case 4: return (Row(T.L("Semanal", "Weekly"), Dashboard.Clock(s.WeeklyRestBy).Replace(" ", "")), Row(T.L("Infracciones", "Infringements"), s.RecentFaults().Count.ToString()));
                case 5: return (Row(Hammers + T.L(" sem", " week"), Hm(s.WeekWork) + "/60h"), Row(Hammers + T.L(" media", " avg"), s.AverageWork == 0 ? "-" : Hm(s.AverageWork) + "/48h"));
                case 6: return s.Owed == 0 ? (T.L("Nada pendiente", "No rest to"), T.L("de compensar", "make up"))
                    : (Row(T.L("Compensar", "Make up"), Hm(s.Owed)), Row(T.L("Plazo", "Within"), Math.Max(0, (s.OweBy - s.Now) / 1440) + T.L(" días", " days")));
                case 7:
                    return f.NavKm > 0.1 ? (Row(T.L("Quedan", "Left"), Math.Ceiling(f.NavKm).ToString("0") + " km"), Row(T.L("Llega", "Arrive"), Dashboard.Clock(f.GameTime + (long)f.NavMin)))
                        : (T.L("Sin ruta en el", "No route in"), T.L("GPS", "the GPS"));
            }

            int need = s.Stop == StopKind.Break ? s.BreakNeed : s.Stop == StopKind.DailyRest ? s.DailyRestNeed : 24 * 60;
            if (s.Activity == Activity.Rest)
            {
                // Descansando de lo que toca: cuánto se lleva y cuánto falta. El juego corre más que el reloj real
                bool due = s.Stop != StopKind.Break && s.DriveLeft <= 0;
                if (!due) need = s.BreakNeed;
                if (due || s.Continuous > 0)
                {
                    int left = Math.Max(0, need - s.ActivityMin);
                    return (Bed + " " + Hm(s.ActivityMin) + " / " + Hm(need), Row(Bed.ToString() + Until + Hm(left), Real(left, f.Scale)));
                }
                return (Row(Wheel.ToString() + Until + Hm(s.DriveLeft), speed), Row(Bed + Hm(s.ActivityMin), Dashboard.Clock(f.GameTime, false)));
            }
            if (Level(s) > 0 && alternate)
            {
                return (s.DriveLeft <= 0 ? T.L("PARA YA", "STOP NOW") : T.L("Para en ", "Stop in ") + s.DriveLeft + " min",
                    s.Stop == StopKind.Break ? T.L("Pausa ", "Break ") + need + " min" : s.Stop == StopKind.DailyRest ? T.L("Descanso ", "Rest ") + need / 60 + " h" : T.L("Descanso semanal", "Weekly rest"));
            }
            // A la derecha, lo que se lleva al volante; si está en otros trabajos se ve que no es pausa
            string now = s.Activity == Activity.Drive ? Wheel + Hm(s.Continuous) : Hammers + Hm(s.ActivityMin);
            return (Row(Wheel.ToString() + Until + Hm(Math.Max(0, s.DriveLeft)), speed), Row(Bed.ToString() + Until + Hm(need), now));
        }

        /// <summary>Trabajo entregado: el anuncio y, alternando, destino, distancia y daños.</summary>
        public static (string top, string bottom) DoneLines(LiveDelivery d, bool alternate) => alternate || d.To == "" ? (T.L("TRABAJO", "JOB"), T.L("TERMINADO", "FINISHED"))
            : (Plain(d.To), Row(Math.Round(d.Km) + "km", Math.Round(d.Damage * 100) + T.L("% daños", "% dmg")));

        /// <summary>Nombres de ciudad con las letras que tiene la pantalla.</summary>
        private static string Plain(string text)
        {
            var r = new System.Text.StringBuilder();
            foreach (char c in text)
            {
                if (Letters.IndexOf(c) >= 0) { r.Append(c); continue; }
                int i = "ŁłØøÆæßĐđı".IndexOf(c);
                char plain = i >= 0 ? "LlOoAasDdi"[i] : c.ToString().Normalize(System.Text.NormalizationForm.FormD)[0];
                r.Append(Letters.IndexOf(plain) >= 0 ? plain : '?');
            }
            return r.Length > Columns ? r.ToString(0, Columns) : r.ToString();
        }

        private static char Sign(Activity a) => a == Activity.Drive ? Wheel : a == Activity.Work ? Hammers : Bed;

        private static string Hm(int min) => Math.Min(99, min / 60).ToString("00") + "h" + (min % 60).ToString("00");

        private static string Fixed(double km) => km.ToString("0.0", System.Globalization.CultureInfo.InvariantCulture);

        private static string Real(int min, double scale)
        {
            if (scale < 1.5 || min == 0) return "";
            double real = min / scale;
            return "~" + (real < 1 ? Math.Ceiling(real * 60) + " s" : real < 100 ? Math.Round(real) + " min" : Math.Round(real / 60) + " h");
        }

        private static string Row(string left, string right) => left + right.PadLeft(Math.Max(right.Length, Columns - left.Length));

        /// <summary>Hay ayudas del juego activadas.</summary>
        public static (string top, string bottom) AidLines(bool alternate) => alternate ? (T.L("AYUDAS", "DRIVING HELP"), T.L("ACTIVADAS", "IS ON"))
            : (T.L("Cierra ETS2 y", "Close ETS2 and"), T.L("pulsa Jugar", "press Play"));

        // --- Dibujo

        /// <param name="light">Pantalla amarilla verdosa con letra oscura, en vez de oscura con letra clara.</param>
        public static void Draw(Graphics g, int screen, bool light, bool alternate, LiveFrame? f, TachoStatus s, bool hasProfile, bool otherProfile, LiveDelivery? done = null, bool aids = false)
        {
            g.SmoothingMode = SmoothingMode.AntiAlias;
            Case(g);
            var (top, bottom) = done != null ? DoneLines(done, alternate) : aids ? AidLines(alternate) : Lines(screen, alternate, f, s, hasProfile, otherProfile);
            int level = aids ? 2 : f == null || !hasProfile || otherProfile ? 0 : Level(s);
            Color back = level == 2 ? Color.FromArgb(176, 28, 24) : level == 1 ? Color.FromArgb(255, 170, 40) : light ? Color.FromArgb(200, 210, 70) : Color.FromArgb(24, 27, 31);
            Color ink = level == 2 || level == 0 && !light ? Color.FromArgb(244, 248, 250) : Color.FromArgb(28, 32, 20);
            if (done != null) (back, ink) = (Color.FromArgb(30, 120, 66), Color.FromArgb(244, 248, 250));
            Display(g, back, ink, top, bottom);
        }

        private static void Case(Graphics g)
        {
            var all = new RectangleF(0, 0, Size.Width, Size.Height);
            Fill(g, all, 10, Color.FromArgb(66, 69, 73), Color.FromArgb(30, 32, 35));
            Fill(g, RectangleF.Inflate(all, -3, -3), 8, Color.FromArgb(48, 51, 54), Color.FromArgb(36, 38, 41));
            foreach (float y in new[] { 30f, 136f })
                foreach (float x in new[] { 11f, Size.Width - 11f }) Disc(g, x, y, 3.2f, Color.FromArgb(12, 13, 14));

            // Marco de la pantalla, con el nombre del programa donde los de verdad llevan la marca
            Fill(g, new RectangleF(18, 8, 312, 86), 4, Color.FromArgb(8, 9, 10), Color.FromArgb(14, 15, 17));
            Label(g, "ETS2 ECONOMY", 9, new RectangleF(23, 9, 160, 14), StringAlignment.Near);

            // Impresora
            Fill(g, new RectangleF(340, 8, 142, 112), 4, Color.FromArgb(20, 21, 23), Color.FromArgb(26, 28, 30));
            Fill(g, new RectangleF(343, 11, 136, 106), 3, Color.FromArgb(52, 55, 58), Color.FromArgb(42, 44, 47));
            using (var line = new Pen(Color.FromArgb(24, 25, 27), 1.5f))
            {
                g.DrawLine(line, 343, 104, 479, 104);
                g.DrawLines(line, new[] { new PointF(390, 26), new PointF(394, 18), new PointF(428, 18), new PointF(432, 26), new PointF(390, 26) });
            }

            foreach (var k in Keys) KeyCap(g, k.Value);
            using (var p = new Pen(Color.White, 1.8f) { StartCap = LineCap.Round, EndCap = LineCap.Round })
            {
                var b = Keys[Key.Back];
                float x = b.X + b.Width / 2, y = b.Y + b.Height / 2;
                g.DrawLines(p, new[] { new PointF(x - 4, y - 6), new PointF(x - 8, y - 2.5f), new PointF(x - 4, y + 1) });
                g.DrawLine(p, x - 8, y - 2.5f, x + 5, y - 2.5f);
                g.DrawArc(p, x + 1, y - 2.5f, 8, 8, 270, 180);
                g.DrawLine(p, x + 5, y + 5.5f, x - 4, y + 5.5f);
            }
            using (var white = new SolidBrush(Color.White))
            {
                foreach (var (key, d) in new[] { (Key.Up, -1), (Key.Down, 1) })
                {
                    var b = Keys[key];
                    float x = b.X + b.Width / 2, y = b.Y + b.Height / 2;
                    g.FillPolygon(white, new[] { new PointF(x - 6, y - 4 * d), new PointF(x + 6, y - 4 * d), new PointF(x, y + 5 * d) });
                }
            }
            Label(g, "OK", 13, Keys[Key.Ok], StringAlignment.Center);

            // Ranuras de tarjeta: la del conductor, con su tarjeta puesta, y la del segundo
            Slot(g, new RectangleF(22, 130, 190, 24), true);
            Slot(g, new RectangleF(292, 130, 190, 24), false);
            KeyCap(g, new RectangleF(220, 131, 30, 22));
            KeyCap(g, new RectangleF(254, 131, 30, 22));
            Label(g, "1", 13, new RectangleF(220, 131, 30, 22), StringAlignment.Center);
            Label(g, "2", 13, new RectangleF(254, 131, 30, 22), StringAlignment.Center);
        }

        private static void KeyCap(Graphics g, RectangleF r)
        {
            Fill(g, RectangleF.Inflate(r, 1.5f, 1.5f), 4, Color.FromArgb(14, 15, 16), Color.FromArgb(22, 23, 25));
            Fill(g, r, 3, Color.FromArgb(70, 73, 77), Color.FromArgb(40, 42, 45));
        }

        private static void Slot(Graphics g, RectangleF r, bool card)
        {
            Fill(g, r, 3, Color.FromArgb(22, 23, 25), Color.FromArgb(28, 30, 32));
            Fill(g, RectangleF.Inflate(r, -3, -3), 2, Color.FromArgb(46, 48, 51), Color.FromArgb(38, 40, 43));
            if (!card) return;
            using var edge = new SolidBrush(Color.FromArgb(225, 230, 232));
            g.FillRectangle(edge, r.X + 14, r.Bottom - 7, r.Width - 28, 2.5f);
        }

        private static void Display(Graphics g, Color back, Color ink, string top, string bottom)
        {
            Fill(g, Lcd, 2, Mix(back, Color.White, 0.06f), Mix(back, Color.Black, 0.12f));
            var on = new List<RectangleF>();
            var off = new List<RectangleF>();
            float x0 = Lcd.X + (Lcd.Width - (Columns * 6 - 1) * Dot) / 2, y0 = Lcd.Y + (Lcd.Height - 17 * Dot) / 2;
            for (int line = 0; line < 2; line++)
            {
                string text = (line == 0 ? top : bottom).PadRight(Columns);
                for (int c = 0; c < Columns; c++)
                {
                    byte[] glyph = Glyph(text[c]);
                    for (int col = 0; col < 5; col++)
                        for (int row = 0; row < 8; row++)
                            ((glyph[col] >> row & 1) == 1 ? on : off).Add(new RectangleF(x0 + (c * 6 + col) * Dot, y0 + (line * 9 + row) * Dot, Dot * 0.9f, Dot * 0.9f));
                }
            }
            using (var b = new SolidBrush(Mix(back, ink, 0.05f))) g.FillRectangles(b, off.ToArray());
            if (on.Count > 0) using (var b = new SolidBrush(ink)) g.FillRectangles(b, on.ToArray());
        }

        private static Color Mix(Color a, Color b, float t) => Color.FromArgb((int)(a.R + (b.R - a.R) * t), (int)(a.G + (b.G - a.G) * t), (int)(a.B + (b.B - a.B) * t));

        private static void Fill(Graphics g, RectangleF r, float radius, Color top, Color bottom)
        {
            using var b = new LinearGradientBrush(RectangleF.Inflate(r, 0, 1), top, bottom, LinearGradientMode.Vertical);
            using var p = Dashboard.Round(r, radius);
            g.FillPath(b, p);
        }

        private static void Disc(Graphics g, float x, float y, float r, Color color)
        {
            using var b = new SolidBrush(color);
            g.FillEllipse(b, x - r, y - r, 2 * r, 2 * r);
        }

        private static void Label(Graphics g, string text, float px, RectangleF r, StringAlignment align)
        {
            using var font = new Font("Segoe UI Semibold", px, GraphicsUnit.Pixel);
            using var brush = new SolidBrush(Color.White);
            using var f = new StringFormat(StringFormatFlags.NoWrap) { Alignment = align, LineAlignment = StringAlignment.Center };
            g.DrawString(text, font, brush, r, f);
        }

        // --- Letra de 5 x 7 puntos: cinco columnas por carácter, el bit bajo es la fila de arriba

        private const string Letters = " !%()+,-./0123456789:<=>?ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz~áéíóúñ\u0001\u0002\u0003\u0004";

        private static readonly byte[] Font5X7 = Bytes(
            "0000000000" + "00005F0000" + "2313086462" + "001C224100" + "0041221C00" + "08083E0808" + "0050300000" + "0808080808" + "0060600000" + "2010080402"
            + "3E5149453E" + "00427F4000" + "4261514946" + "2141454B31" + "1814127F10" + "2745454539" + "3C4A494930" + "0171090503" + "3649494936" + "064949291E"
            + "0036360000" + "0814224100" + "1414141414" + "0041221408" + "0201510906"
            + "7E1111117E" + "7F49494936" + "3E41414122" + "7F4141221C" + "7F49494941" + "7F09090901" + "3E4149497A" + "7F0808087F" + "00417F4100" + "2040413F01"
            + "7F08142241" + "7F40404040" + "7F020C027F" + "7F0408107F" + "3E4141413E" + "7F09090906" + "3E4151215E" + "7F09192946" + "4649494931" + "01017F0101"
            + "3F4040403F" + "1F2040201F" + "3F4038403F" + "6314081463" + "0708700807" + "6151494543"
            + "2054545478" + "7F48444438" + "3844444420" + "384444487F" + "3854545418" + "087E090102" + "0C5252523E" + "7F08040478" + "00447D4000" + "2040443D00"
            + "7F10284400" + "00417F4000" + "7C04180478" + "7C08040478" + "3844444438" + "7C14141408" + "081414187C" + "7C08040408" + "4854545420" + "043F444020"
            + "3C4040207C" + "1C2040201C" + "3C4030403C" + "4428102844" + "0C5050503C" + "4464544C44" + "0804081008"
            + "2054565578" + "3854565518" + "00487A4100" + "3844464538" + "3C4042217C" + "7A110A0A70"
            + "1C222A221C" + "7C10101070" + "6215081562" + "3E1C08007F");

        private static byte[] Bytes(string hex)
        {
            var b = new byte[hex.Length / 2];
            for (int i = 0; i < b.Length; i++) b[i] = Convert.ToByte(hex.Substring(i * 2, 2), 16);
            return b;
        }

        private static byte[] Glyph(char c)
        {
            int i = Letters.IndexOf(c);
            if (i < 0) i = Letters.IndexOf('?');
            var g = new byte[5];
            Array.Copy(Font5X7, i * 5, g, 0, 5);
            return g;
        }

        /// <summary>Para las pruebas: todos los caracteres del texto tienen dibujo.</summary>
        public static bool CanShow(string text)
        {
            if (Font5X7.Length != Letters.Length * 5 || text.Length > Columns) return false;
            foreach (char c in text) if (Letters.IndexOf(c) < 0) return false;
            return true;
        }
    }
}
