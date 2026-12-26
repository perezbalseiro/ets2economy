using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Imaging;
using System.Runtime.InteropServices;
using System.Windows.Forms;

namespace Ets2Economy
{
    /// <summary>
    /// Instrucción en el centro del juego. Es una ventana normal, translúcida, que deja pasar los clics y no toma el foco: se puede
    /// seguir conduciendo o pulsando los menús que tiene debajo.
    /// </summary>
    public sealed class GuideForm : Form
    {
        private const int Width96 = 760;
        private string _key = "";
        private DateTime _until;
        private GuideStep? _drawn;
        private Rectangle _screen;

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
        public void Tell(GuideStep? step, Rectangle? screen, DateTime now)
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
            bool changed = _drawn == null || _drawn.Title != step.Title || _drawn.Text != step.Text || _screen != screen.Value;
            if (Visible && !changed) return;
            _drawn = step;
            _screen = screen.Value;
            float scale = Math.Min(Dpi() * Math.Max(1, _screen.Height / 1080f / Dpi()), _screen.Width * 0.9f / Width96);
            using var image = Render(step, scale);
            var at = new Point(_screen.X + (_screen.Width - image.Width) / 2, _screen.Y + (_screen.Height - image.Height) / 2);
            if (!Visible) Show();
            Put(image, at);
        }

        private static float Dpi() { using var g = Graphics.FromHwnd(IntPtr.Zero); return g.DpiX / 96f; }

        /// <summary>Dibuja la instrucción sobre fondo transparente.</summary>
        public static Bitmap Render(GuideStep s, float scale)
        {
            const float pad = 30, title = 36, text = 23, gap = 10;
            float inner = Width96 - 2 * pad;
            using var center = new StringFormat { Alignment = StringAlignment.Center };
            using var bold = new Font("Segoe UI Semibold", title, GraphicsUnit.Pixel);
            using var plain = new Font("Segoe UI", text, GraphicsUnit.Pixel);
            float h1, h2;
            using (var probe = new Bitmap(1, 1)) using (var g = Graphics.FromImage(probe))
            {
                h1 = g.MeasureString(s.Title, bold, (int)inner, center).Height;
                h2 = g.MeasureString(s.Text, plain, (int)inner, center).Height;
            }
            float height = pad * 1.6f + h1 + gap + h2;
            var image = new Bitmap((int)Math.Ceiling(Width96 * scale), (int)Math.Ceiling(height * scale), PixelFormat.Format32bppPArgb);
            using (var g = Graphics.FromImage(image))
            {
                g.ScaleTransform(scale, scale);
                g.SmoothingMode = SmoothingMode.AntiAlias;
                g.TextRenderingHint = System.Drawing.Text.TextRenderingHint.AntiAlias; // ClearType no sirve sobre transparente
                using (var back = new SolidBrush(s.Urgent ? Color.FromArgb(175, 120, 18, 16) : Color.FromArgb(150, 8, 16, 20)))
                using (var shape = Dashboard.Round(new RectangleF(0, 0, Width96 - 1, height - 1), 16)) g.FillPath(back, shape);
                Write(g, s.Title, bold, s.Urgent ? Color.White : Dashboard.Accent, new RectangleF(pad, pad * 0.8f, inner, h1 + 4), center);
                Write(g, s.Text, plain, Color.White, new RectangleF(pad, pad * 0.8f + h1 + gap, inner, h2 + 4), center);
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
