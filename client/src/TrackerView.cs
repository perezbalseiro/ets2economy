using System.Drawing;
using System.Globalization;
using System.Linq;
using System.Windows.Forms;

namespace Ets2Economy
{
    /// <summary>El tracker dentro de la ventana del programa: crece con ella.</summary>
    public sealed class TrackerView : Control
    {
        private readonly Tracker _tracker;

        public TrackerView(Tracker tracker)
        {
            _tracker = tracker;
            BackColor = Dashboard.Back;
            SetStyle(ControlStyles.OptimizedDoubleBuffer | ControlStyles.AllPaintingInWmPaint | ControlStyles.UserPaint | ControlStyles.ResizeRedraw, true);
        }

        protected override void OnPaint(PaintEventArgs e)
        {
            var (scale, x, y) = Dashboard.Fit(ClientSize, Dashboard.TrackerSize);
            if (scale <= 0) return;
            e.Graphics.TranslateTransform(x, y);
            e.Graphics.ScaleTransform(scale, scale);
            Dashboard.DrawTracker(e.Graphics, _tracker.Frame, _tracker.Status, _tracker.HasProfile, _tracker.OtherProfile);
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
