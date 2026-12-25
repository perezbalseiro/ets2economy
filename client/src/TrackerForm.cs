using System;
using System.Drawing;
using System.Globalization;
using System.Linq;
using System.Windows.Forms;

namespace Ets2Economy
{
    /// <summary>Ventana para la segunda pantalla. Se puede estirar o poner a pantalla completa (F11): todo crece con ella.</summary>
    public sealed class TrackerForm : Form
    {
        private readonly Tracker _tracker;
        private readonly Settings _settings;
        private readonly Button _toOverlay;
        private bool _full;

        public TrackerForm(Tracker tracker, Settings settings, Icon icon)
        {
            _tracker = tracker;
            _settings = settings;
            Text = "ETS2 Economy: tracker";
            Icon = icon;
            BackColor = Dashboard.Back;
            DoubleBuffered = true;
            ResizeRedraw = true;
            KeyPreview = true;
            MinimumSize = new Size(480, 340);
            ClientSize = new Size(Dashboard.TrackerSize.Width, Dashboard.TrackerSize.Height);
            StartPosition = FormStartPosition.CenterScreen;
            var saved = Numbers(settings.TrackerBounds, 4);
            if (saved != null)
            {
                var b = new Rectangle(saved[0], saved[1], saved[2], saved[3]);
                if (OnScreen(b)) { StartPosition = FormStartPosition.Manual; Bounds = b; }
            }
            if (settings.TrackerMaximized) WindowState = FormWindowState.Maximized;

            _toOverlay = new Button { Text = T.L("Tacógrafo sobre el juego", "Tachograph over the game"), FlatStyle = FlatStyle.Flat, BackColor = Dashboard.Accent, ForeColor = Color.Black };
            _toOverlay.FlatAppearance.BorderSize = 0;
            _toOverlay.Click += (_, _) => _tracker.ShowOverlay();
            Controls.Add(_toOverlay);
            Place();

            KeyDown += (_, e) =>
            {
                if (e.KeyCode == Keys.F11 || e.KeyCode == Keys.Escape && _full) FullScreen();
            };
            DoubleClick += (_, _) => FullScreen();
            Resize += (_, _) => Place();
        }

        private void FullScreen()
        {
            if (!_full) Remember();
            _full = !_full;
            WindowState = FormWindowState.Normal; // sin pasar por normal, maximizada no cubre la barra de tareas
            FormBorderStyle = _full ? FormBorderStyle.None : FormBorderStyle.Sizable;
            if (_full || _settings.TrackerMaximized) WindowState = FormWindowState.Maximized;
        }

        private void Place()
        {
            var (scale, x, y) = Dashboard.Fit(ClientSize, Dashboard.TrackerSize);
            if (scale <= 0) return;
            var r = Dashboard.OverlayButton;
            _toOverlay.Bounds = new Rectangle((int)(x + r.X * scale), (int)(y + r.Y * scale), (int)(r.Width * scale), (int)(r.Height * scale));
            var old = _toOverlay.Font;
            _toOverlay.Font = new Font("Segoe UI Semibold", Math.Max(6, 14 * scale), GraphicsUnit.Pixel);
            if (old != Font) old.Dispose();
        }

        protected override void OnPaint(PaintEventArgs e)
        {
            base.OnPaint(e);
            var (scale, x, y) = Dashboard.Fit(ClientSize, Dashboard.TrackerSize);
            if (scale <= 0) return;
            e.Graphics.TranslateTransform(x, y);
            e.Graphics.ScaleTransform(scale, scale);
            Dashboard.DrawTracker(e.Graphics, _tracker.Frame, _tracker.Status, _tracker.HasProfile, _tracker.OtherProfile);
        }

        private void Remember()
        {
            if (_full) return;
            _settings.TrackerMaximized = WindowState == FormWindowState.Maximized;
            var b = WindowState == FormWindowState.Normal ? Bounds : RestoreBounds;
            _settings.TrackerBounds = $"{b.X},{b.Y},{b.Width},{b.Height}";
        }

        protected override void OnVisibleChanged(EventArgs e)
        {
            base.OnVisibleChanged(e);
            if (!Visible) { Remember(); _tracker.SaveSettings(); }
        }

        protected override void OnFormClosing(FormClosingEventArgs e)
        {
            Remember();
            _tracker.SaveSettings();
            base.OnFormClosing(e);
        }

        /// <summary>Posición guardada, o null si está vacía o no es válida.</summary>
        public static int[]? Numbers(string text, int count)
        {
            var parts = text.Split(',');
            var n = parts.Select(p => int.TryParse(p, NumberStyles.Integer, CultureInfo.InvariantCulture, out int v) ? v : (int?)null).ToArray();
            return n.Length == count && n.All(v => v.HasValue) ? n.Select(v => v!.Value).ToArray() : null;
        }

        /// <summary>La pantalla donde estaba puede no seguir conectada.</summary>
        public static bool OnScreen(Rectangle b) => Screen.AllScreens.Any(s => { var i = Rectangle.Intersect(s.WorkingArea, b); return i.Width >= 80 && i.Height >= 40; });
    }
}
