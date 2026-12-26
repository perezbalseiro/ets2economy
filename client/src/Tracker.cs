using System;
using System.IO;
using System.Media;
using System.Windows.Forms;

namespace Ets2Economy
{
    /// <summary>Lee el juego cuatro veces por segundo, lleva el tacógrafo y maneja el tacógrafo sobre el juego.</summary>
    public sealed class Tracker : IDisposable
    {
        private readonly Settings _settings;
        private readonly bool _saveSettings;
        private readonly LiveReader _reader = new LiveReader();
        private readonly Timer _timer = new Timer { Interval = 250 };
        private Tachograph _tacho = new Tachograph();
        private string? _profile;
        private TachoLog? _log;
        private readonly string _telemetry;
        private string _file = "";
        private bool _dirty;
        private DateTime _saved = DateTime.MinValue;
        private int _warned; // 0 nada, 1 quedan 15 min, 2 límite pasado
        // Fin de trabajo: el tacógrafo lo anuncia y se cierra al salir al menú
        private static readonly TimeSpan Announce = TimeSpan.FromSeconds(20), MenuPause = TimeSpan.FromSeconds(10), Shortest = TimeSpan.FromSeconds(5);
        private string _session = "";
        private int _deliveries, _ended;
        private LiveJob? _job;
        private DateTime _endedAt = DateTime.MinValue, _pausedAt = DateTime.MinValue;
        private bool _seen, _closing; // _seen: el trabajo en curso ya ha abierto el tacógrafo; _closing: falta cerrarlo
        private OverlayForm? _overlay;

        /// <param name="save">false: no guarda la posición de las ventanas (pruebas).</param>
        /// <param name="telemetry">Carpeta donde deja las infracciones y horas para la web.</param>
        public Tracker(Settings settings, bool save = true, string? telemetry = null)
        {
            _telemetry = telemetry ?? TelemetryReader.DefaultDir;
            _saveSettings = save;
            _settings = settings;
            _timer.Tick += (_, _) => Tick();
            _timer.Start();
        }

        public LiveFrame? Frame { get; private set; }
        public TachoStatus Status { get; private set; } = new Tachograph().Status();

        /// <summary>Hay una lectura nueva del juego.</summary>
        public event Action? Updated;

        /// <summary>El jugador pide el tracker desde el tacógrafo.</summary>
        public event Action? TrackerWanted;

        public bool OverlayVisible => _overlay != null && _overlay.Visible;

        /// <summary>El último trabajo se acaba de cancelar.</summary>
        public bool Cancelled { get; private set; }

        /// <summary>Entrega que se está anunciando.</summary>
        public LiveDelivery? Finished { get; private set; }

        /// <summary>Se acaba de volver a activar una ayuda del juego: el tacógrafo lo avisa unos segundos.</summary>
        public bool AidWarning => DateTime.UtcNow < _aidUntil;
        private DateTime _aidUntil;

        public void WarnAids()
        {
            _aidUntil = DateTime.UtcNow + Announce;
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
            _log = profile == null ? null : new TachoLog(_telemetry, profile);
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
            Jobs(DateTime.UtcNow);
            if (_dirty && (Frame == null || DateTime.UtcNow - _saved > TimeSpan.FromSeconds(10))) Save();
            if (OverlayVisible) _overlay!.Refreshed();
            Updated?.Invoke();
        }

        /// <summary>Abre el tacógrafo al empezar un trabajo y lo cierra al salir al menú después de terminarlo. Las horas siguen contando.</summary>
        private void Jobs(DateTime now)
        {
            var f = Frame;
            if (f == null || OtherProfile || !HasProfile)
            {
                // Se ha cerrado el juego, o ya no es la partida de la web
                if (_seen || _closing) _overlay?.Hide();
                _seen = _closing = false;
                Finished = null;
                Cancelled = false;
                return;
            }
            bool same = f.Session == _session;
            if (same && f.Ended > _ended)
            {
                bool delivered = f.Deliveries > _deliveries;
                Finished = delivered ? f.Delivery ?? new LiveDelivery() : null;
                if (Finished != null) Finished.To = _job?.To ?? "";
                Cancelled = !delivered;
                _endedAt = now;
                _closing = true;
            }
            _session = f.Session;
            _ended = f.Ended;
            _deliveries = f.Deliveries;
            if (!f.Paused) _pausedAt = DateTime.MinValue;
            else if (_pausedAt == DateTime.MinValue) _pausedAt = now;

            // El juego puede retirar el trabajo antes o después de avisar de que ha terminado
            if (f.Job == null) _seen = false;
            else if (!_seen && !f.Paused)
            {
                _seen = true;
                _closing = false;
                Finished = null;
                Cancelled = false;
                if (_settings.TachoAuto) ShowOverlay();
            }
            if (f.Job != null && !_closing) _job = f.Job;
            if (now - _endedAt >= Announce) { Finished = null; Cancelled = false; }

            // En el menú el juego está en pausa. Tras un trabajo rápido, además, ya no hay camión; con camión propio basta una pausa larga
            if (!_closing || !f.Paused || now - _endedAt < Shortest || f.TruckId != "" && now - _pausedAt < MenuPause) return;
            _closing = false;
            _overlay?.Hide();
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

        public void OpenTracker() => TrackerWanted?.Invoke();

        public void ShowOverlay()
        {
            _overlay ??= new OverlayForm(this, _settings);
            _overlay.Show();
        }

        public void ToggleOverlay()
        {
            if (OverlayVisible) _overlay!.Hide();
            else ShowOverlay();
        }

        /// <summary>Jugar con o sin tacógrafo. Vale también para el trabajo en curso.</summary>
        public void SetAuto(bool on)
        {
            _settings.TachoAuto = on;
            SaveSettings();
            if (!on) _overlay?.Hide();
            else if (_seen) ShowOverlay();
        }

        public void Dispose()
        {
            _timer.Dispose();
            _overlay?.Dispose();
            Save();
        }
    }
}
