using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Runtime.InteropServices;
using System.Windows.Forms;

namespace Ets2Economy
{
    /// <summary>
    /// Tacógrafo siempre visible encima del juego. Es una ventana normal de Windows que no quita el foco al juego: no se
    /// mete en ETS2 ni en DirectX, que es lo que haría desconfiar a un antivirus. El aparato lo dibuja TachoDevice.
    /// </summary>
    public sealed class OverlayForm : Form
    {
        private const int NcHitTest = 0x84, NcRightUp = 0xA5, ExitSizeMove = 0x232, HitClient = 1, HitCaption = 2, MouseActivate = 0x21, NoActivate = 3;
        private readonly Tracker _tracker;
        private readonly Settings _settings;
        private readonly ContextMenuStrip _menu = new ContextMenuStrip();
        private readonly float _dpi;
        private readonly ToolTip _tip = new ToolTip { ShowAlways = true };
        private TachoDevice.Key _hover;
        private int _ticks, _screen;

        [DllImport("user32.dll")] private static extern bool SetWindowPos(IntPtr window, IntPtr after, int x, int y, int w, int h, uint flags);

        public OverlayForm(Tracker tracker, Settings settings)
        {
            _tracker = tracker;
            _settings = settings;
            using (var g = Graphics.FromHwnd(IntPtr.Zero)) _dpi = g.DpiX / 96f;
            Text = "ETS2 Economy: " + T.L("tacógrafo", "tachograph");
            FormBorderStyle = FormBorderStyle.None;
            ShowInTaskbar = false;
            DoubleBuffered = true;
            StartPosition = FormStartPosition.Manual;
            BackColor = Dashboard.Back;
            Opacity = Math.Min(1, Math.Max(0.4, settings.OverlayOpacity));
            Rescale(settings.OverlayScale);
            var saved = TrackerForm.Numbers(settings.OverlayPosition, 2);
            var area = Screen.PrimaryScreen.WorkingArea;
            Location = saved != null && TrackerForm.OnScreen(new Rectangle(saved[0], saved[1], Width, Height)) ? new Point(saved[0], saved[1]) : new Point(area.Right - Width - 24, area.Top + 24);
            BuildMenu();
        }

        protected override bool ShowWithoutActivation => true;

        protected override CreateParams CreateParams
        {
            get
            {
                var p = base.CreateParams;
                // NOACTIVATE, TOOLWINDOW (fuera de Alt+Tab) y TOPMOST. Con la propiedad TopMost, WinForms sí le quitaría el foco al juego.
                p.ExStyle |= 0x08000000 | 0x80 | 0x8;
                return p;
            }
        }

        private void BuildMenu()
        {
            void Item(string text, bool on, Action act) { var i = new ToolStripMenuItem(text) { Checked = on }; i.Click += (_, _) => { act(); _tracker.SaveSettings(); BuildMenu(); }; _menu.Items.Add(i); }
            _menu.Items.Clear();
            foreach (var (es, en, scale) in new[] { ("Pequeño", "Small", 0.8), ("Mediano", "Medium", 1.0), ("Grande", "Large", 1.35), ("Muy grande", "Extra large", 1.8) })
                Item(T.L(es, en), Math.Abs(_settings.OverlayScale - scale) < 0.01, () => { _settings.OverlayScale = scale; Rescale(scale); });
            _menu.Items.Add(new ToolStripSeparator());
            foreach (int percent in new[] { 100, 90, 75, 60 })
                Item(T.L("Opacidad ", "Opacity ") + percent + " %", Math.Abs(_settings.OverlayOpacity * 100 - percent) < 1, () => Opacity = _settings.OverlayOpacity = percent / 100.0);
            _menu.Items.Add(new ToolStripSeparator());
            Item(T.L("Pantalla amarilla", "Yellow display"), _settings.OverlayLight, () => { _settings.OverlayLight = !_settings.OverlayLight; Invalidate(); });
            Item(T.L("Aviso sonoro", "Warning sound"), _settings.TachoSound, () => _settings.TachoSound = !_settings.TachoSound);
            _menu.Items.Add(new ToolStripSeparator());
            Item(T.L("Volver al tracker", "Back to the tracker"), false, _tracker.ShowTracker);
            Item(T.L("Ocultar (Ctrl+F9)", "Hide (Ctrl+F9)"), false, Hide);
        }

        private float Factor => (float)Math.Min(3, Math.Max(0.5, _settings.OverlayScale)) * _dpi;

        private void Rescale(double scale)
        {
            float f = Factor;
            Size = new Size((int)(TachoDevice.Size.Width * f), (int)(TachoDevice.Size.Height * f));
            using var path = Dashboard.Round(new RectangleF(0, 0, Width, Height), 10 * f);
            var old = Region;
            Region = new Region(path);
            old?.Dispose();
            Invalidate();
        }

        /// <summary>Hay datos nuevos.</summary>
        public void Refreshed()
        {
            Invalidate();
            // Al recuperar el foco, el juego puede ponerse por encima
            if (++_ticks % 4 == 0 && !_menu.Visible) SetWindowPos(Handle, new IntPtr(-1), 0, 0, 0, 0, 0x1 | 0x2 | 0x10);
        }

        protected override void OnPaint(PaintEventArgs e)
        {
            base.OnPaint(e);
            e.Graphics.ScaleTransform(Factor, Factor);
            // Con un aviso activo, dos segundos de cifras y dos de texto
            TachoDevice.Draw(e.Graphics, _screen, _settings.OverlayLight, _ticks / 8 % 2 == 0, _tracker.Frame, _tracker.Status, _tracker.HasProfile, _tracker.OtherProfile, _tracker.Finished, _tracker.AidWarning);
        }

        private TachoDevice.Key KeyAt(Point client) => TachoDevice.KeyAt(new PointF(client.X / Factor, client.Y / Factor));

        /// <summary>Vuelve a la pantalla de tiempos, por ejemplo al saltar un aviso.</summary>
        public void ShowMain() { _screen = 0; Invalidate(); }

        public void Press(TachoDevice.Key key)
        {
            if (key == TachoDevice.Key.Back) _tracker.ShowTracker();
            else if (key == TachoDevice.Key.Ok) ShowMain();
            else if (key != TachoDevice.Key.None)
            {
                _screen = (_screen + (key == TachoDevice.Key.Down ? 1 : TachoDevice.Screens - 1)) % TachoDevice.Screens;
                Invalidate();
            }
        }

        protected override void OnMouseMove(MouseEventArgs e)
        {
            base.OnMouseMove(e);
            var key = KeyAt(e.Location);
            if (key == _hover) return;
            _hover = key;
            _tip.SetToolTip(this, key == TachoDevice.Key.Back ? T.L("Volver al tracker", "Back to the tracker") : key == TachoDevice.Key.Ok ? T.L("Pantalla principal", "Main screen")
                : key == TachoDevice.Key.Up ? T.L("Pantalla anterior", "Previous screen") : key == TachoDevice.Key.Down ? T.L("Pantalla siguiente", "Next screen") : "");
        }

        protected override void OnMouseUp(MouseEventArgs e)
        {
            base.OnMouseUp(e);
            if (e.Button == MouseButtons.Left) Press(KeyAt(e.Location));
            if (e.Button == MouseButtons.Right) _menu.Show(Cursor.Position);
        }

        protected override void WndProc(ref Message m)
        {
            if (m.Msg == MouseActivate) { m.Result = new IntPtr(NoActivate); return; }
            if (m.Msg == NcRightUp) { _menu.Show(Cursor.Position); return; }
            base.WndProc(ref m);
            // Se arrastra desde cualquier punto, como si todo fuera barra de título
            if (m.Msg == NcHitTest && (int)m.Result == HitClient)
            {
                int at = unchecked((int)m.LParam.ToInt64());
                if (KeyAt(PointToClient(new Point((short)at, (short)(at >> 16)))) == TachoDevice.Key.None) m.Result = new IntPtr(HitCaption);
            }
            if (m.Msg == ExitSizeMove)
            {
                _settings.OverlayPosition = Left + "," + Top;
                _tracker.SaveSettings();
            }
        }

        protected override void Dispose(bool disposing)
        {
            if (disposing) { _menu.Dispose(); _tip.Dispose(); }
            base.Dispose(disposing);
        }
    }
}
