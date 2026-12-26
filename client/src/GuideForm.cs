using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Imaging;
using System.Runtime.InteropServices;
using System.Windows.Forms;

namespace Ets2Economy
{
    /// <summary>
    /// Instrucción sobre el juego: en el centro al conducir y arriba en los menús, donde ETS2 abre sus ventanas en el centro. Es una
    /// ventana normal, algo translúcida, que deja pasar los clics y no toma el foco: se puede
    /// seguir conduciendo o pulsando los menús que tiene debajo.
    /// </summary>
    public sealed class GuideForm : Form
    {
        private const int Width96 = 760;
        private string _key = "";
        private DateTime _until;
        private GuideStep? _drawn;
        private Rectangle _screen;
        private bool _menu;

        public GuideForm()
        {
            Text = "ETS2 Economy: " + T.L("instrucciones", "instructions");
            FormBorderStyle = FormBorderStyle.None;
            ShowInTaskbar = false;
            StartPosition = FormStartPosition.Manual;
        }

        protected override bool ShowWithoutActivation => true;

        protected override CreateParams CreateParams
        {
            get
            {
                var p = base.CreateParams;
                // LAYERED y TRANSPARENT (los clics pasan al juego), NOACTIVATE, TOOLWINDOW y TOPMOST
                p.ExStyle |= 0x80000 | 0x20 | 0x08000000 | 0x80 | 0x8;
                return p;
            }
        }

        /// <summary>Se llama con cada lectura del juego.</summary>
        /// <param name="step">null: no hay nada que decir.</param>
        /// <param name="screen">Pantalla del juego; null si no se ve.</param>
        /// <param name="menu">El juego está en un menú o en pausa.</param>
        public void Tell(GuideStep? step, Rectangle? screen, bool menu, DateTime now)
        {
            if (step == null) _key = "";
            else if (step.Key != _key && screen != null)
            {
                _key = step.Key;
                _until = step.Seconds == 0 ? DateTime.MaxValue : now.AddSeconds(step.Seconds);
            }
            if (step == null || screen == null || step.Key != _key || now >= _until)
            {
                if (Visible) Hide();
                return;
            }
            bool changed = _drawn == null || _drawn.Title != step.Title || _drawn.Text != step.Text || _screen != screen.Value || _menu != menu;
            if (Visible && !changed) return;
            _drawn = step;
            _screen = screen.Value;
            _menu = menu;
            float scale = Math.Min(Dpi() * Math.Max(1, _screen.Height / 1080f / Dpi()), _screen.Width * 0.9f / Width96);
            using var image = Render(step, scale, menu);
            var at = Place(_screen, image.Size, menu);
            if (!Visible) Show();
            Put(image, at);
        }

        private static float Dpi() { using var g = Graphics.FromHwnd(IntPtr.Zero); return g.DpiX / 96f; }

        public static Point Place(Rectangle screen, Size image, bool menu) =>
            new Point(screen.X + (screen.Width - image.Width) / 2, screen.Y + (menu ? screen.Height / 25 : (screen.Height - image.Height) / 2));

        /// <summary>Dibuja la instrucción. En los menús hay textos debajo: el fondo es casi opaco para que no se mezclen.</summary>
        public static Bitmap Render(GuideStep s, float scale, bool menu)
        {
            const float pad = 30, title = 36, text = 23, gap = 10;
            float inner = Width96 - 2 * pad;
            using var center = new StringFormat { Alignment = StringAlignment.Center };
            // Los pasos numerados se leen mejor alineados
            using var body = new StringFormat { Alignment = s.Text.StartsWith("1.") ? StringAlignment.Near : StringAlignment.Center };
            using var bold = new Font("Segoe UI Semibold", title, GraphicsUnit.Pixel);
            using var plain = new Font("Segoe UI", text, GraphicsUnit.Pixel);
            float h1, h2;
            using (var probe = new Bitmap(1, 1)) using (var g = Graphics.FromImage(probe))
            {
                h1 = g.MeasureString(s.Title, bold, (int)inner, center).Height;
                h2 = g.MeasureString(s.Text, plain, (int)inner, body).Height;
            }
            float height = pad * 1.6f + h1 + gap + h2;
            var image = new Bitmap((int)Math.Ceiling(Width96 * scale), (int)Math.Ceiling(height * scale), PixelFormat.Format32bppPArgb);
            using (var g = Graphics.FromImage(image))
            {
                g.ScaleTransform(scale, scale);
                g.SmoothingMode = SmoothingMode.AntiAlias;
                g.TextRenderingHint = System.Drawing.Text.TextRenderingHint.AntiAlias; // ClearType no sirve sobre transparente
                using (var back = new SolidBrush(Color.FromArgb(menu ? 245 : 215, s.Urgent ? Color.FromArgb(120, 18, 16) : Color.FromArgb(8, 16, 20))))
                using (var shape = Dashboard.Round(new RectangleF(0, 0, Width96 - 1, height - 1), 16))
                {
                    g.FillPath(back, shape);
                    using var edge = new Pen(s.Urgent ? Color.White : Dashboard.Accent, 2);
                    using var line = Dashboard.Round(new RectangleF(1, 1, Width96 - 3, height - 3), 15);
                    g.DrawPath(edge, line);
                }
                Write(g, s.Title, bold, s.Urgent ? Color.White : Dashboard.Accent, new RectangleF(pad, pad * 0.8f, inner, h1 + 4), center);
                Write(g, s.Text, plain, Color.White, new RectangleF(pad, pad * 0.8f + h1 + gap, inner, h2 + 4), body);
            }
            return image;
        }

        /// <summary>Con sombra, para que se lea también sobre nieve o de día.</summary>
        private static void Write(Graphics g, string text, Font font, Color color, RectangleF r, StringFormat format)
        {
            using var shadow = new SolidBrush(Color.FromArgb(200, 0, 0, 0));
            using var ink = new SolidBrush(color);
            var s = r;
            s.Offset(1.5f, 1.5f);
            g.DrawString(text, font, shadow, s, format);
            g.DrawString(text, font, ink, r, format);
        }

        // --- Ventana con transparencia por píxel

        [StructLayout(LayoutKind.Sequential, Pack = 1)] private struct Blend { public byte Op, Flags, Alpha, Format; }
        [DllImport("user32.dll", SetLastError = true)] private static extern bool UpdateLayeredWindow(IntPtr window, IntPtr screen, ref Point at, ref Size size, IntPtr source, ref Point from, int key, ref Blend blend, int flags);
        [DllImport("user32.dll")] private static extern IntPtr GetDC(IntPtr window);
        [DllImport("user32.dll")] private static extern int ReleaseDC(IntPtr window, IntPtr dc);
        [DllImport("gdi32.dll")] private static extern IntPtr CreateCompatibleDC(IntPtr dc);
        [DllImport("gdi32.dll")] private static extern bool DeleteDC(IntPtr dc);
        [DllImport("gdi32.dll")] private static extern IntPtr SelectObject(IntPtr dc, IntPtr o);
        [DllImport("gdi32.dll")] private static extern bool DeleteObject(IntPtr o);

        private void Put(Bitmap image, Point at)
        {
            IntPtr screen = GetDC(IntPtr.Zero), dc = CreateCompatibleDC(screen), bitmap = image.GetHbitmap(Color.FromArgb(0)), old = SelectObject(dc, bitmap);
            var size = image.Size;
            var from = Point.Empty;
            var blend = new Blend { Alpha = 255, Format = 1 }; // AC_SRC_ALPHA
            UpdateLayeredWindow(Handle, screen, ref at, ref size, dc, ref from, 0, ref blend, 2); // ULW_ALPHA
            SelectObject(dc, old);
            DeleteObject(bitmap);
            DeleteDC(dc);
            ReleaseDC(IntPtr.Zero, screen);
        }
    }

    /// <summary>Dónde está la ventana de ETS2.</summary>
    public static class GameWindow
    {
        [DllImport("user32.dll")] private static extern IntPtr GetForegroundWindow();
        [DllImport("user32.dll")] private static extern bool IsIconic(IntPtr window);
        [DllImport("user32.dll")] private static extern bool IsWindowVisible(IntPtr window);
        private static IntPtr _window;

        /// <summary>
        /// Pantalla del juego, o null si está minimizado o el jugador tiene delante otro programa. Si ese otro programa está en otra
        /// pantalla, el juego se sigue viendo.
        /// </summary>
        public static Rectangle? Visible()
        {
            if (_window == IntPtr.Zero || !IsWindowVisible(_window)) _window = GameInstall.Window();
            if (_window == IntPtr.Zero || IsIconic(_window)) return null;
            var screen = Screen.FromHandle(_window);
            var front = GetForegroundWindow();
            return front == _window || front != IntPtr.Zero && Screen.FromHandle(front).DeviceName != screen.DeviceName ? screen.Bounds : (Rectangle?)null;
        }
    }
}
