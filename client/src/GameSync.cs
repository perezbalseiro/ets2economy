using System;
using System.IO;
using System.Text;
using System.Threading;

namespace Ets2Economy
{
    public enum SyncState
    {
        /// <summary>El juego tiene lo mismo que la web.</summary>
        Done,
        /// <summary>Hay cambios, pero el jugador está conduciendo o lleva un trabajo.</summary>
        Waiting,
        /// <summary>Guardando, preparando la partida o cargándola.</summary>
        Working,
        /// <summary>La partida está preparada, pero ETS2 no ha respondido: la tiene que cargar el jugador.</summary>
        LoadByHand,
        /// <summary>Guardando para cerrar ETS2, o cerrándolo.</summary>
        Leaving,
    }

    /// <summary>
    /// Pone en el juego, sin cerrarlo, lo que manda la web. ETS2 no deja cambiar el dinero ni los trabajos en memoria, así que se
    /// hace con sus guardados: se toma uno reciente (o se pide un guardado rápido), la web le pone sus valores y se pide una carga
    /// rápida. Nunca con un trabajo en marcha ni conduciendo.
    /// </summary>
    public sealed class GameSync
    {
        private static readonly TimeSpan Calm = TimeSpan.FromSeconds(3), Settled = TimeSpan.FromSeconds(2), SaveLimit = TimeSpan.FromSeconds(20), LoadLimit = TimeSpan.FromSeconds(12),
            Read = TimeSpan.FromSeconds(10), CloseLimit = TimeSpan.FromSeconds(30);

        private readonly GameProfile _profile;
        private readonly string _log;
        private readonly Func<string, bool> _press;
        private readonly Func<string, string?> _prepare;
        private readonly Action<bool> _close;
        private readonly Func<DateTime> _now;
        private DateTime _busy, _savePressed = DateTime.MinValue, _loadPressed = DateTime.MinValue, _leaveFrom = DateTime.MinValue, _closed = DateTime.MinValue;
        private string? _rejected; // guardado que no servía, para no enviarlo otra vez
        private long _logPos;

        /// <param name="home">Carpeta que se pasa al juego en -homedir.</param>
        /// <param name="gameWasOpen">El juego ya estaba abierto: lo guardado puede ser anterior a lo que se ha conducido.</param>
        /// <param name="press">Pide al plugin "Save" o "Load"; false si no está.</param>
        /// <param name="prepare">Pasa un guardado por la web y devuelve la carpeta con el resultado; null si ese guardado no sirve.</param>
        /// <param name="close">Cierra el juego; true si hay que forzarlo.</param>
        public GameSync(string home, GameProfile profile, bool gameWasOpen, Func<string, bool> press, Func<string, string?> prepare, Action<bool> close, Func<DateTime>? now = null)
        {
            _profile = profile;
            _log = Path.Combine(home, "Euro Truck Simulator 2", "game.log.txt");
            _press = press;
            _prepare = prepare;
            _close = close;
            _now = now ?? (() => DateTime.UtcNow);
            _busy = gameWasOpen ? _now() : DateTime.MinValue;
        }

        public SyncState State { get; private set; } = SyncState.Done;

        /// <summary>Se llama cada segundo.</summary>
        /// <param name="frame">Estado del juego; null si no está abierto con la web.</param>
        /// <param name="needed">La web y el juego no coinciden.</param>
        /// <param name="leave">Ya no hay nada que conducir: se cierra el juego en cuanto esté guardado, sin volver a cargarlo.</param>
        /// <param name="atOnce">Ha seguido conduciendo por su cuenta: se cierra sin esperar a que pare.</param>
        /// <returns>true si acaba de preparar la partida con los valores actuales de la web</returns>
        public bool Step(LiveFrame? frame, bool needed, bool leave = false, bool atOnce = false)
        {
            var now = _now();
            if (frame == null) { State = SyncState.Done; _savePressed = _loadPressed = _leaveFrom = _closed = DateTime.MinValue; return false; }
            bool busy = frame.Job != null || frame.Speed > 1;
            if (busy) _busy = now;

            if (_loadPressed != DateTime.MinValue)
            {
                if (Loaded()) { _loadPressed = DateTime.MinValue; State = SyncState.Done; }
                else if (now - _loadPressed > LoadLimit) { _loadPressed = DateTime.MinValue; State = SyncState.LoadByHand; }
                return false;
            }
            if (leave) return Leave(now, busy, atOnce);
            _leaveFrom = _closed = DateTime.MinValue;
            if (!needed)
            {
                // Si estaba esperando a que la cargue a mano y ya lo ha hecho, o ha seguido jugando, el aviso sobra
                if (State != SyncState.LoadByHand || busy || Loaded()) State = SyncState.Done;
                return false;
            }
            if (busy || now - _busy < Calm) { _savePressed = DateTime.MinValue; State = SyncState.Waiting; return false; }

            State = SyncState.Working;
            string? save = Fresh(now);
            if (save == null) { AskSave(now); return false; }
            string? ready = _prepare(save);
            if (ready == null) { _rejected = Stamp(save); return false; }
            GameProfiles.WriteQuickSave(_profile, ready);
            _savePressed = DateTime.MinValue;
            _logPos = File.Exists(_log) ? new FileInfo(_log).Length : 0;
            if (_press("Load")) _loadPressed = _now();
            else State = SyncState.LoadByHand;
            return true;
        }

        /// <summary>
        /// Primero la partida: hasta que ETS2 no la ha guardado después de lo último que se condujo no se cierra. La web la recogerá en el
        /// siguiente «Jugar», con lo que guarde el juego al salir.
        /// </summary>
        private bool Leave(DateTime now, bool busy, bool atOnce)
        {
            State = SyncState.Leaving;
            if (_closed != DateTime.MinValue)
            {
                if (now - _closed > CloseLimit) { _close(true); _closed = now; }
                return false;
            }
            if (_leaveFrom == DateTime.MinValue) _leaveFrom = now;
            if (!atOnce)
            {
                if (busy || now - _busy < Calm) { _savePressed = DateTime.MinValue; return false; }
                if (Fresh(now) == null) { AskSave(now); return false; }
                if (now - _leaveFrom < Read) return false; // que dé tiempo a leer por qué
            }
            _close(false);
            _closed = now;
            return false;
        }

        /// <summary>Tras una entrega el juego guarda solo a los pocos segundos; el guardado rápido lo adelanta cuando ETS2 lo admite.</summary>
        private void AskSave(DateTime now)
        {
            if (_savePressed != DateTime.MinValue && now - _savePressed <= SaveLimit) return;
            _press("Save");
            _savePressed = now;
        }

        /// <summary>El último guardado, si es posterior a lo último que se condujo y ya está escrito del todo.</summary>
        private string? Fresh(DateTime now)
        {
            string? save = GameProfiles.LatestSave(_profile);
            if (save == null || Stamp(save) == _rejected) return null;
            var written = File.GetLastWriteTimeUtc(Path.Combine(save, "game.sii"));
            return written >= _busy && now - written >= Settled ? save : null;
        }

        private static string Stamp(string save) => save + "|" + File.GetLastWriteTimeUtc(Path.Combine(save, "game.sii")).Ticks;

        /// <summary>El juego apunta en su registro cada partida que carga.</summary>
        private bool Loaded()
        {
            if (!File.Exists(_log)) return false;
            try
            {
                using var f = new FileStream(_log, FileMode.Open, FileAccess.Read, FileShare.ReadWrite | FileShare.Delete);
                if (f.Length < _logPos) _logPos = 0;
                f.Seek(_logPos, SeekOrigin.Begin);
                using var r = new StreamReader(f, Encoding.UTF8);
                return r.ReadToEnd().Contains(" : Loading save. ");
            }
            catch (IOException) { return false; }
        }

        /// <summary>Pide al plugin que pulse guardado rápido ("Save") o carga rápida ("Load").</summary>
        public static bool Press(string what)
        {
            if (!EventWaitHandle.TryOpenExisting("Local\\ETS2Economy" + what, out var e)) return false;
            using (e) return e.Set();
        }
    }
}
