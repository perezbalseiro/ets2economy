using System;
using System.Drawing;
using System.IO;
using System.Media;
using System.Windows.Forms;

namespace Ets2Economy
{
    /// <summary>Lee el juego cuatro veces por segundo, lleva el tacógrafo y reparte los datos entre la ventana y el overlay.</summary>
    public sealed class Tracker : IDisposable
    {
        private readonly Settings _settings;
        private readonly Icon _icon;
        private readonly bool _saveSettings;
        private readonly LiveReader _reader = new LiveReader();
        private readonly Timer _timer = new Timer { Interval = 250 };
        private Tachograph _tacho = new Tachograph();
        private string? _profile;
        private TachoLog? _log;
        private string _file = "";
        private bool _dirty;
        private DateTime _saved = DateTime.MinValue;
        private int _warned; // 0 nada, 1 quedan 15 min, 2 límite pasado
        // Fin de trabajo: el tacógrafo lo anuncia, se cierra y vuelve con el siguiente
        private const int FinishedSeconds = 20;
        private string _session = "";
        private int _deliveries;
        private LiveJob? _job;
        private DateTime _finishedAt;
        private bool _closedByDelivery, _idle;
        private TrackerForm? _window;
        private OverlayForm? _overlay;

        /// <param name="save">false: no guarda la posición de las ventanas (pruebas).</param>
        public Tracker(Settings settings, Icon icon, bool save = true)
        {
            _saveSettings = save;
            _settings = settings;
            _icon = icon;
            _timer.Tick += (_, _) => Tick();
            _timer.Start();
        }

        public LiveFrame? Frame { get; private set; }
        public TachoStatus Status { get; private set; } = new Tachograph().Status();

        /// <summary>Entrega que se está anunciando.</summary>
        public LiveDelivery? Finished { get; private set; }

        /// <summary>Se acaba de volver a activar una ayuda del juego: el tacógrafo lo avisa unos segundos.</summary>
        public bool AidWarning => DateTime.UtcNow < _aidUntil;
        private DateTime _aidUntil;

        public void WarnAids()
        {
            _aidUntil = DateTime.UtcNow.AddSeconds(FinishedSeconds);
            if (_settings.TachoSound) SystemSounds.Exclamation.Play();
        }

        /// <summary>Hay cuenta conectada. Sin ella no se sabe de quién es el tacógrafo y no se apunta nada.</summary>
        public bool HasProfile => _profile != null;

        /// <summary>El juego está abierto con otro perfil: sus horas no son de la partida de la web.</summary>
        public bool OtherProfile => Frame != null && _profile != null && Frame.Profile != "" && Frame.Profile != _profile;

        /// <param name="profile">Perfil de la web, o null si no hay cuenta conectada.</param>
        public void UseProfile(string? profile, string owner)
        {
            string file = profile == null ? "" : Tachograph.FileFor(owner);
            if (profile == _profile && file == _file) return;
            // Al reconectar pasa por null: se conserva lo que hay hasta saber quién entra
            _profile = profile;
            _log = profile == null ? null : new TachoLog(TelemetryReader.DefaultDir, profile);
            if (profile == null) { Save(); return; }
            if (file == _file) return;
            Save();
            _file = file;
            _tacho = Tachograph.Load(file);
            Status = _tacho.Status();
            _warned = 0;
        }

        private void Tick()
        {
            Frame = _reader.Read();
            if (Frame != null && _profile != null && Frame.Profile == _profile)
            {
                if (_tacho.Record(Frame, DateTime.UtcNow))
                {
                    _dirty = true;
                    Status = _tacho.Status();
                    Warn();
                }
                try { _log?.Update(Frame, _tacho, Status); }
                catch (Exception e) when (e is IOException || e is UnauthorizedAccessException) { /* solo falta en el historial de la web */ }
            }
            Deliveries(DateTime.UtcNow);
            if (_dirty && (Frame == null || DateTime.UtcNow - _saved > TimeSpan.FromSeconds(10))) Save();
            if (_window != null && _window.Visible) _window.Invalidate();
            if (_overlay != null && _overlay.Visible) _overlay.Refreshed();
        }

        /// <summary>Solo afecta a la ventana: las horas de conducción y descanso siguen contando de un trabajo a otro.</summary>
        private void Deliveries(DateTime now)
        {
            if (Frame != null)
            {
                bool delivered = Frame.Session == _session && Frame.Deliveries > _deliveries;
                _session = Frame.Session;
                _deliveries = Frame.Deliveries;
                if (delivered)
                {
                    Finished = Frame.Delivery ?? new LiveDelivery();
                    Finished.To = _job?.To ?? "";
                    _finishedAt = now;
                    _idle = false;
                }
                // El juego puede retirar el trabajo antes o después de avisar de la entrega
                if (Frame.Job == null) _idle = true;
                else if (_idle || Finished == null)
                {
                    bool next = _idle;
                    _idle = false;
                    _job = Frame.Job;
                    if (next && Finished != null) Finished = null; // ya ha cogido otro: no hay nada que cerrar
                    if (next && _closedByDelivery)
                    {
                        _closedByDelivery = false;
                        if (_window == null || !_window.Visible) ShowOverlay();
                    }
                }
            }
            if (Finished == null || now - _finishedAt < TimeSpan.FromSeconds(FinishedSeconds)) return;
            Finished = null;
            if (_overlay == null || !_overlay.Visible) return;
            _overlay.Hide();
            _closedByDelivery = true;
        }

        private void Warn()
        {
            int level = TachoDevice.Level(Status);
            if (level > _warned)
            {
                if (_settings.TachoSound) SystemSounds.Exclamation.Play();
                _overlay?.ShowMain();
            }
            _warned = level;
        }

        private void Save()
        {
            if (!_dirty || _file == "") return;
            _saved = DateTime.UtcNow;
            try { _tacho.Save(_file); _dirty = false; }
            catch (Exception e) when (e is IOException || e is UnauthorizedAccessException) { /* se reintenta en la siguiente */ }
        }

        public void SaveSettings()
        {
            if (!_saveSettings) return;
            try { _settings.Save(); }
            catch (Exception e) when (e is IOException || e is UnauthorizedAccessException) { /* solo se pierde la posición de la ventana */ }
        }

        public void ShowTracker()
        {
            if (_window == null || _window.IsDisposed) _window = new TrackerForm(this, _settings, _icon);
            _overlay?.Hide();
            _window.Show();
            if (_window.WindowState == FormWindowState.Minimized) _window.WindowState = FormWindowState.Normal;
            _window.Activate();
        }

        /// <summary>Convierte el tracker en el tacógrafo sobre el juego.</summary>
        public void ShowOverlay()
        {
            _closedByDelivery = false;
            _overlay ??= new OverlayForm(this, _settings);
            _window?.Hide();
            _overlay.Show();
        }

        public void ToggleOverlay()
        {
            if (_overlay != null && _overlay.Visible) _overlay.Hide();
            else ShowOverlay();
        }

        public void Dispose()
        {
            _timer.Dispose();
            _window?.Close();
            _overlay?.Dispose();
            Save();
        }
    }
}
