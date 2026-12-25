using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Runtime.InteropServices;
using System.Text;
using System.Threading.Tasks;
using System.Windows.Forms;

namespace Ets2Economy
{
    public sealed class MainForm : Form
    {
        private static readonly Color Back = Color.FromArgb(15, 26, 32), Panel = Color.FromArgb(23, 37, 45), Ink = Color.FromArgb(232, 240, 243),
            Muted = Color.FromArgb(150, 170, 180), Accent = Color.FromArgb(255, 193, 7), Good = Color.FromArgb(90, 200, 130), Bad = Color.FromArgb(240, 110, 100);

        private readonly Settings _settings = Settings.Load();
        private TelemetryReader? _telemetry;
        private GameProfile? _profile;
        private readonly Timer _timer = new Timer { Interval = 5000 }, _syncTimer = new Timer { Interval = 1000 };
        private readonly LiveReader _liveReader = new LiveReader();
        private GameSync? _sync;
        private bool _syncing, _moneyChanged; // _moneyChanged: ETS2 ha pagado o cobrado un trabajo por su cuenta
        private SyncState _shown = SyncState.Done;
        private readonly TextBox _token = new TextBox { UseSystemPasswordChar = true };
        private readonly Label _account = Status(), _dlc = Status(), _save = Status(), _plugin = Status(), _live = Status(), _version = Status(), _exam = Status();
        private readonly Tracker _tracker;
        private readonly Button _connect, _play, _install, _download, _pay;
        private readonly Control _examCard, _tripCard;
        private WebApi? _api;
        private Dictionary<string, object> _state = new Dictionary<string, object>();
        private bool _cityMissing;
        private string _owner = "";
        private int _career;
        private string _cap = ""; // owned, exam (tasa pagada) o none
        private string _job = ""; // trabajo aceptado en la web y sin empezar
        private int _fee; // tasa del examen del CAP, en v€
        private bool _passed; // acaba de aprobarlo
        private string _failure = ""; // por qué se suspendió el último examen
        private string _homeCity = "", _name = "", _userRoot = GameProfiles.UserRoot;
        private int _playerId;
        private bool _pumping;
        private DateTime _launched = DateTime.MinValue;

        /// <param name="updated">Esta copia acaba de sustituir a una versión anterior.</param>
        public MainForm(bool updated = false)
        {
            Text = "ETS2 Economy " + Updater.Version;
            using (var icon = new MemoryStream(GameInstall.Resource("icon.ico"))) Icon = new Icon(icon);
            Font = new Font("Segoe UI", 9.75f);
            AutoScaleMode = AutoScaleMode.Dpi;
            AutoScaleDimensions = new SizeF(96, 96);
            BackColor = Back;
            ForeColor = Ink;
            ClientSize = new Size(600, 735);
            FormBorderStyle = FormBorderStyle.FixedSingle;
            MaximizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;
            _tracker = new Tracker(_settings, Icon);

            _connect = MakeButton(T.L("Conectar", "Connect"), async () => await Connect());
            _install = MakeButton(T.L("Elegir la carpeta de ETS2…", "Choose the ETS2 folder…"), async () => await ChooseGame());
            _play = MakeButton(T.L("Jugar", "Play"), async () => await Play());
            _pay = MakeButton("", async () => await PayExam());
            _download = MakeButton(T.L("Descargar la nueva versión", "Download the new version"), () => Process.Start(_settings.Url.TrimEnd('/') + T.L("/es/panel/configuracion/api-tracker", "/en/dashboard/settings/api-tracker"))?.Dispose());
            _download.Visible = false;
            var stack = new FlowLayoutPanel { Dock = DockStyle.Fill, FlowDirection = FlowDirection.TopDown, WrapContents = false, Padding = new Padding(14, 12, 14, 8), AutoScroll = true };
            stack.Controls.Add(new Label { Text = T.L("Versión ", "Version ") + Updater.Version, AutoSize = true, ForeColor = Accent, Font = new Font("Segoe UI Semibold", 15f), Margin = new Padding(3, 0, 3, 0) });
            stack.Controls.Add(_version);
            stack.Controls.Add(_download);
            stack.Controls.Add(Row(MakeButton(T.L("Tracker", "Tracker"), _tracker.ShowTracker),
                MakeButton(T.L("Tacógrafo sobre el juego", "Tachograph over the game"), _tracker.ToggleOverlay),
                new Label { Text = T.L("Ctrl+F9 lo pone y lo quita", "Ctrl+F9 toggles it"), AutoSize = true, ForeColor = Muted, Margin = new Padding(6, 9, 3, 3) }));
            stack.Controls.Add(Card(T.L("1. Tu cuenta", "1. Your account"),
                T.L("Crea un token en la web, en Configuración › API - Tracker, y pégalo aquí.", "Create a token on the website, under Settings › API - Tracker, and paste it here."), Row(_token, 380, _connect), _account, _dlc));
            _examCard = Card(T.L("Antes de jugar: el examen del CAP", "Before you play: the CPC exam"),
                T.L("Sin el CAP no puedes trabajar. ETS2 empieza siempre con una entrega obligatoria: paga aquí la tasa y esa entrega será tu examen. Es un examen, así que no se cobra. Suspendes si ETS2 te multa por un choque, aunque sea leve, o si la carga llega con un 10 % de daños o más, y habría que volver a pagar.",
                    "You cannot work without the CPC. ETS2 always starts with a mandatory delivery: pay the fee here and that delivery will be your exam. It is an exam, so you are not paid for it. You fail if ETS2 fines you for a crash, however light, or if the cargo arrives with 10% damage or more, and you would have to pay again."),
                _pay, _exam);
            _examCard.Visible = false;
            stack.Controls.Add(_examCard);
            stack.Controls.Add(Card(T.L("2. Jugar", "2. Play"),
                T.L("«Jugar» abre ETS2 con un perfil solo para la web, con tu ciudad, tu dinero y tus carnets. Entra siempre desde aquí. Para tus partidas normales, cierra ETS2 y ábrelo desde Steam como siempre: no hay que deshacer nada.",
                    "“Play” opens ETS2 with a profile just for the website, with your city, money and licences. Always start from here. For your normal games, close ETS2 and open it from Steam as usual: there is nothing to undo."),
                _play, _save));
            var licenses = new LinkLabel { Text = T.L("Licencias", "Licences"), AutoSize = true, LinkColor = Muted, Margin = new Padding(6, 0, 0, 0) };
            licenses.LinkClicked += (_, _) => MessageBox.Show(this, Encoding.UTF8.GetString(GameInstall.Resource("sdk_license.txt")), "SCS SDK");
            stack.Controls.Add(_tripCard = Card(T.L("3. Tu viaje en la web", "3. Your trip on the website"),
                T.L("El plugin lee el viaje mientras conduces. Se pone al pulsar «Jugar» y se quita al cargar, así que no está en tus partidas normales. Al abrir el juego, ETS2 avisará de que se usan funciones avanzadas del SDK: acéptalo.",
                    "The plugin reads your trip while you drive. It is added when you press “Play” and removed once loaded, so it is never in your normal games. When the game starts, ETS2 will warn that advanced SDK features are in use: accept it."),
                Row(_install), _plugin, _live));
            var manual = new LinkLabel { Text = T.L("Manual de uso", "User manual"), AutoSize = true, LinkColor = Accent, Margin = new Padding(6, 0, 12, 0) };
            manual.LinkClicked += (_, _) => Process.Start(_settings.Url.TrimEnd('/') + T.L("/es/manual", "/en/manual"))?.Dispose();
            stack.Controls.Add(Row(manual, licenses));
            Controls.Add(stack);

            _timer.Tick += async (_, _) => { RemovePlugin(); await Pump(); };
            _syncTimer.Tick += async (_, _) => await SyncGame();
            _syncTimer.Start();
            Shown += async (_, _) =>
            {
                RefreshSave();
                RefreshPlugin();
                _token.Text = _settings.GetToken();
                _timer.Start(); // También con una versión antigua, que retira el plugin que quede
                if (!await CheckVersion(!updated)) return;
                if (_token.Text != "") await Connect();
                await Pump();
            };
        }

        // --- Tecla del tacógrafo. RegisterHotKey no vigila el teclado: Windows solo avisa de esa combinación.

        private const int HotkeyMessage = 0x0312, ModControl = 2, KeyF9 = 0x78;

        [DllImport("user32.dll")] private static extern bool RegisterHotKey(IntPtr window, int id, int modifiers, int key);

        protected override void OnHandleCreated(EventArgs e)
        {
            base.OnHandleCreated(e);
            RegisterHotKey(Handle, 1, ModControl, KeyF9); // si la usa otro programa, queda el botón
        }

        protected override void WndProc(ref Message m)
        {
            if (m.Msg == HotkeyMessage) _tracker.ToggleOverlay();
            base.WndProc(ref m);
        }

        protected override void OnFormClosed(FormClosedEventArgs e)
        {
            _tracker.Dispose();
            base.OnFormClosed(e);
        }

        // --- Versión

        /// <summary>true si se puede seguir. Con una versión antigua se actualiza y se cierra o, si no puede, no deja jugar.</summary>
        /// <param name="install">false: solo avisar, para no repetir una actualización que no ha servido.</param>
        private async Task<bool> CheckVersion(bool install)
        {
            ClientRelease? latest;
            var web = new WebApi(_settings.Url, "");
            try { latest = await Task.Run(() => web.Latest()); }
            catch (ApiException) { Set(_version, T.L("No se ha podido comprobar si es la última.", "Could not check whether it is the latest."), Muted); return true; }
            if (latest == null) { Set(_version, "", Muted); return true; }
            if (!Updater.IsNewer(latest.Version, Updater.Version)) { Set(_version, T.L("Es la última versión.", "This is the latest version."), Good); return true; }

            _connect.Enabled = _play.Enabled = false;
            string error = "";
            if (install)
            {
                Set(_version, T.L($"Actualizando a la {latest.Version}…", $"Updating to {latest.Version}…"), Accent);
                try
                {
                    await Task.Run(() => Updater.Install(web, latest));
                    Application.Exit();
                    return false;
                }
                catch (Exception e) { error = " " + Explain(e); }
            }
            _download.Visible = true;
            Set(_version, T.L($"Hay una versión nueva, la {latest.Version}. Con esta no se puede jugar: descarga la nueva y borra esta.",
                $"There is a new version, {latest.Version}. This one can no longer be used to play: download the new one and delete this one.") + error, Bad);
            return false;
        }

        // --- 1. Cuenta

        private async Task Connect()
        {
            string token = _token.Text.Trim();
            if (token == "") { Set(_account, T.L("Pega primero el token.", "Paste the token first."), Bad); return; }
            _connect.Enabled = _passed = false;
            Set(_account, T.L("Conectando…", "Connecting…"), Muted);
            try
            {
                var api = new WebApi(_settings.Url, token);
                var me = await Task.Run(() => api.Me());
                _api = api;
                _playerId = Convert.ToInt32(me["player_id"]);
                _career = me.TryGetValue("career", out var n) ? Convert.ToInt32(n) : 0; // reinicios de la cuenta
                api.Career = _career;
                _owner = GameProfiles.OwnerId(_playerId, _career);
                _settings.SetToken(token);
                _userRoot = me["game_profile_path"] is string p && Directory.Exists(GameProfiles.NormalizeRoot(p)) ? GameProfiles.NormalizeRoot(p) : GameProfiles.UserRoot;
                _settings.Save();
                Apply(me);
            }
            catch (Exception e)
            {
                _api = null;
                Set(_account, Explain(e), Bad);
            }
            await SendDlcs();
            PrepareProfile();
            _connect.Enabled = true;
        }

        private void Apply(Dictionary<string, object> me)
        {
            _state = (Dictionary<string, object>)me["state"];
            _homeCity = Convert.ToString(me["residence_name"]);
            _name = Convert.ToString(me["display_name"]);
            // La web no envía estos hasta que se publica esta versión
            _cap = me.TryGetValue("cap", out var c) ? Convert.ToString(c) : "";
            _failure = me.TryGetValue("cap_failed", out var why) && why is Dictionary<string, object> w ? Failure(w) : "";
            _job = me.TryGetValue("job", out var j) && j is Dictionary<string, object> job && !(job["started"] is true)
                ? T.L($"{job["cargo"]}, {job["from"]} - {job["to"]}", $"{job["cargo_en"]}, {job["from_en"]} - {job["to_en"]}") : "";
            _fee = me.TryGetValue("cap_fee", out var f) ? Convert.ToInt32(f) : 0;
            Set(_account, T.L($"Conectado como {_name}. Saldo {_state["money"]:N0} v€, residencia en {_homeCity}.",
                $"Connected as {_name}. Balance v€{_state["money"]:N0}, home in {_homeCity}."), Good);
        }

        private static string Failure(Dictionary<string, object> why)
        {
            if (why["crashed"] is true) return T.L("Suspendiste el último examen: ETS2 te multó por un choque.", "You failed your last exam: ETS2 fined you for a crash.");
            double damage = Convert.ToDouble(why["damage"]) * 100;
            return T.L($"Suspendiste el último examen: la carga llegó con un {damage:0} % de daños.", $"You failed your last exam: the cargo arrived with {damage:0}% damage.");
        }

        /// <summary>Al conectar, la web recibe los DLC instalados para ofrecer solo zonas y vehículos que el jugador tiene.</summary>
        private async Task SendDlcs()
        {
            var api = _api;
            if (api == null) { Set(_dlc, "", Muted); return; }
            string game = _settings.GameDir;
            if (game == "") { Set(_dlc, T.L("Para detectar tus DLC necesito la carpeta del juego: elígela en el paso 3.", "To detect your DLCs, the game folder is needed: choose it in step 3."), Muted); return; }
            try
            {
                var n = await Task.Run(() => api.SendDlcs(GameInstall.DlcFiles(game)));
                _cityMissing = n.TryGetValue("residence_ok", out var ok) && ok is false;
                Set(_dlc, T.L($"DLC detectados: {n["maps"]} de mapas y {n["other"]} de vehículos, remolques y carga.", $"DLCs detected: {n["maps"]} map and {n["other"]} vehicle, trailer and cargo."), Good);
            }
            catch (Exception e) { Set(_dlc, T.L("DLC sin detectar. ", "DLCs not detected. ") + Explain(e), Bad); }
        }

        // --- 2. De la web al juego

        /// <summary>La primera vez crea el perfil de la web; después lo encuentra por su marca.</summary>
        private void PrepareProfile()
        {
            _profile = null;
            _telemetry = null;
            _sync = null;
            _tracker.UseProfile(null, "");
            if (_api != null)
            {
                if (GameInstall.IsRunning() && !GameProfiles.Exists(GameProfiles.Home, _owner))
                {
                    // Ni se copia el perfil de la 0.1 ni se aparta el de antes de un reinicio con el juego guardando en ellos
                    _play.Enabled = false;
                    Set(_save, T.L("Cierra ETS2 y vuelve a pulsar «Conectar».", "Close ETS2 and press “Connect” again."), Bad);
                    return;
                }
                try
                {
                    if (GameProfiles.Retire(GameProfiles.Home, _playerId, _career)) TelemetryReader.Discard(TelemetryReader.DefaultDir);
                    _profile = GameProfiles.Ensure(GameProfiles.Home, _userRoot, _owner, _name, out _);
                    _telemetry = new TelemetryReader(TelemetryReader.DefaultDir, _profile.Name);
                    _tracker.UseProfile(_profile.Name, _owner);
                    var api = _api;
                    var profile = _profile;
                    _sync = new GameSync(GameProfiles.Home, profile, GameInstall.IsRunning(), GameSync.Press, save => SaveSync.Run(api, profile, save, true));
                    if (GameProfiles.LatestSave(_profile) == null && !_cityMissing) StartSave.Write(_profile, _state);
                }
                catch (Exception e) when (e is IOException || e is UnauthorizedAccessException || e is ApiException)
                {
                    _profile = null;
                    _play.Enabled = false;
                    Set(_save, Explain(e), Bad);
                    return;
                }
            }
            RefreshSave();
        }

        private void RefreshSave()
        {
            bool pay = _profile != null && !_cityMissing && MustPay;
            _play.Enabled = _profile != null && !_cityMissing && !pay;
            _pay.Text = T.L($"Pagar el examen del CAP ({_fee:N0} v€)", $"Pay for the CPC exam (v€{_fee:N0})");
            Set(_exam, pay ? _failure : "", Bad);
            _examCard.Visible = pay;
            _tripCard.Visible = !pay; // No cabe todo, y hasta jugar no hace falta
            if (_profile == null) Set(_save, T.L("Conecta primero tu cuenta.", "Connect your account first."), Muted);
            else if (_cityMissing) Set(_save, T.L($"Tu residencia es {_homeCity} y no tienes instalado el DLC de esa ciudad: ETS2 no puede empezar ahí.",
                $"Your home is {_homeCity} and the DLC for that city is not installed: ETS2 cannot start there."), Bad);
            else if (pay) Set(_save, T.L("Paga primero el examen del CAP, aquí arriba.", "Pay for the CPC exam first, just above."), Accent);
            else
            {
                string text = T.L($"Todo listo. Empiezas en {_homeCity}.", $"All set. You start in {_homeCity}.");
                if (_cap == "none" || _cap == "exam") text += T.L(" El garaje que tienes ahí es cedido, no tuyo: ETS2 obliga a tener uno.", " The garage you have there is on loan, not yours: ETS2 requires one.");
                if (_cap == "exam") text += T.L(" Tu próxima entrega es el examen del CAP.", " Your next delivery is the CPC exam.");
                if (_cap == "none") text += T.L(" No te llega el saldo para el examen del CAP, así que tu próxima entrega no contará. Puedes empezar de cero en la web, en Configuración.",
                    " Your balance does not cover the CPC exam, so your next delivery will not count. You can start over on the website, under Settings.");
                Set(_save, text, _cap == "none" ? Accent : Good);
            }
        }

        /// <summary>ETS2 obliga a hacer la primera entrega: no se juega sin pagar antes el examen, salvo que no llegue el saldo.</summary>
        private bool MustPay => _cap == "none" && _fee > 0 && Convert.ToInt64(_state["money"]) >= _fee;

        private async Task PayExam()
        {
            var api = _api;
            if (api == null) return;
            _pay.Enabled = _connect.Enabled = false;
            Set(_exam, T.L("Pagando…", "Paying…"), Muted);
            string error = "";
            try { Apply(await Task.Run(() => api.PayExam())); }
            catch (Exception e) { error = Explain(e); }
            RefreshSave();
            if (error != "") Set(_exam, error, Bad);
            _pay.Enabled = _connect.Enabled = true;
        }

        private async Task Play()
        {
            if (_api == null || _profile == null) return;
            if (GameInstall.IsRunning()) { Set(_save, T.L("ETS2 ya está abierto. Ciérralo y vuelve a pulsar «Jugar».", "ETS2 is already open. Close it and press “Play” again."), Bad); return; }
            if (_settings.GameDir == "") { Set(_plugin, NoGame(), Bad); return; }
            _play.Enabled = _connect.Enabled = false;
            // El programa puede llevar días abierto
            if (!await CheckVersion(true)) return;
            // Desde que se conectó, el jugador puede haber pagado el examen o reiniciado la cuenta en la web
            await Connect();
            var api = _api;
            var profile = _profile;
            if (api == null || profile == null || _cityMissing || MustPay) return;
            _play.Enabled = _connect.Enabled = false;
            Set(_save, T.L("Preparando la partida…", "Preparing the save…"), Muted);
            try
            {
                string source = GameProfiles.LatestSave(profile)!;
                await Task.Run(() => SaveSync.Run(api, profile, source));
                GameInstall.InstallPlugin(_settings.GameDir);
                _launched = DateTime.UtcNow;
                GameInstall.Launch(GameProfiles.Home);
                Set(_save, T.L($"Abriendo ETS2. Dentro del juego:\n1. Acepta el aviso de funciones avanzadas del SDK.\n2. Arriba a la derecha tiene que poner «{profile.Name}». Si no, elígelo en «Cambiar trayectoria».\n3. Pulsa «Iniciar trayectoria» o, si ya has jugado, «Continuar trayectoria».{ExamNote()}{WorkNote()}",
                    $"Opening ETS2. In the game:\n1. Accept the notice about advanced SDK features.\n2. The top right corner must say “{profile.Name}”. If not, choose it in “Change Career”.\n3. Press “Start Career” or, if you have already played, “Continue Career”.{ExamNote()}{WorkNote()}"), Accent);
            }
            catch (Exception e)
            {
                Set(_save, Explain(e), Bad);
                _launched = DateTime.MinValue;
                RemovePlugin();
            }
            _play.Enabled = _connect.Enabled = true;
        }

        private string WorkNote() => _cap != "owned" ? "" : _job != "" ? T.L($"\n4. Ve a «Mercado de trabajo › Trabajo rápido»: ahí está tu trabajo ({_job}).", $"\n4. Go to “Job Market › Quick Job”: your job is there ({_job}).")
            : T.L("\nNo tienes ningún trabajo aceptado. Acepta uno en la Bolsa de trabajo de la web y aparecerá en «Trabajo rápido».", "\nYou have no accepted job. Accept one on the website Job board and it will appear under “Quick Job”.");

        private string ExamNote() => _cap == "exam" ? T.L("\n4. Tu próxima entrega es el examen del CAP: suspendes con una multa por choque o con un 10 % de daños en la carga. No se cobra: el dinero que te dé ETS2 se quita al terminar.", "\n4. Your next delivery is the CPC exam: a fine for a crash or 10% cargo damage fails it. It is not paid: any money ETS2 gives you is removed when it ends.")
            : _cap == "none" ? T.L("\nNo has pagado el examen del CAP: esta entrega no contará.", "\nYou have not paid for the CPC exam: this delivery will not count.") : "";

        // --- 3. Del juego a la web

        private void RefreshPlugin()
        {
            if (_settings.GameDir == "" || !GameInstall.IsGame(_settings.GameDir)) _settings.GameDir = GameInstall.Find() ?? "";
            _install.Visible = _settings.GameDir == "";
            Set(_plugin, _settings.GameDir == "" ? NoGame() : T.L("ETS2 encontrado.", "ETS2 found."), _settings.GameDir == "" ? Muted : Good);
            RemovePlugin();
        }

        private static string NoGame() => T.L("No encuentro ETS2: elige su carpeta.", "ETS2 not found: choose its folder.");

        /// <summary>
        /// El plugin se aparta solo al cargarse. Esto quita el que quede si el juego no llegó a abrirse o es de la versión 0.1:
        /// con él puesto, la protección contra ransomware de Windows no deja al juego guardar los perfiles normales.
        /// </summary>
        private void RemovePlugin()
        {
            if (_settings.GameDir == "" || DateTime.UtcNow - _launched < TimeSpan.FromMinutes(3) || GameInstall.IsRunning()) return;
            try { GameInstall.RemovePlugin(_settings.GameDir); }
            catch (Exception e) when (e is IOException || e is UnauthorizedAccessException) { Set(_plugin, Explain(e), Bad); }
        }

        private async Task ChooseGame()
        {
            using var d = new FolderBrowserDialog { Description = T.L("Carpeta donde está instalado Euro Truck Simulator 2", "Folder where Euro Truck Simulator 2 is installed") };
            if (d.ShowDialog(this) != DialogResult.OK) return;
            if (!GameInstall.IsGame(d.SelectedPath)) { Set(_plugin, T.L("En esa carpeta no está el juego.", "The game is not in that folder."), Bad); return; }
            _settings.GameDir = d.SelectedPath;
            _settings.Save();
            RefreshPlugin();
            await SendDlcs();
        }

        private async Task Pump()
        {
            var api = _api;
            var reader = _telemetry;
            if (_pumping || api == null || reader == null) return;
            _pumping = true;
            try
            {
                int sent = reader.EventsSent, ended = reader.JobsEnded;
                await Task.Run(() => reader.Pump(api.SendEvents));
                if (reader.JobsEnded > ended) _moneyChanged = true;
                if (_cap == "exam" && reader.EventsSent > sent) await CheckExam(api);
                if (GameInstall.IsRunning() && !GameInstall.IsWebGame(GameProfiles.Home)) Set(_live, T.L("ETS2 está abierto con tus partidas normales: no se envía nada a la web. Para jugar con la web, ciérralo y pulsa «Jugar».",
                    "ETS2 is open with your normal games: nothing is sent to the website. To play with the website, close it and press “Play”."), Accent);
                else if (reader.OtherProfile) Set(_live, T.L("Estás jugando sin el perfil de la web: ese viaje no se envía. Abre ETS2 con «Jugar».", "You are playing without the website profile: that trip is not sent. Open ETS2 with “Play”."), Muted);
                else if (reader.LastSample == null) Set(_live, T.L("Esperando al juego.", "Waiting for the game."), Muted);
                else Set(_live, Live(reader), Good);
            }
            catch (Exception e) { Set(_live, T.L("Se reintentará: ", "Will retry: ") + Explain(e), Bad); }
            _pumping = false;
        }

        /// <summary>
        /// Deja el juego con los valores de la web en cuanto se separan: al acabar un trabajo o si la web cambia (un trabajo aceptado,
        /// una compra…). Con ETS2 cerrado no hace falta: «Jugar» ya prepara la partida.
        /// </summary>
        private async Task SyncGame()
        {
            var (api, sync, profile) = (_api, _sync, _profile);
            if (_syncing || api == null || sync == null || profile == null || !_connect.Enabled) return;
            _syncing = true;
            try
            {
                var frame = _liveReader.Read();
                if (frame != null && frame.Profile != profile.Name) frame = null;
                bool needed = frame != null && api.Sync != "" && (_moneyChanged || api.Sync != GameProfiles.Applied(profile));
                if (await Task.Run(() => sync.Step(frame, needed)))
                {
                    _moneyChanged = false;
                    Apply(await Task.Run(() => api.Me()));
                }
                if (frame != null && sync.State != _shown) ShowSync(sync.State);
                _shown = sync.State;
            }
            catch (Exception e)
            {
                Set(_save, T.L("No se ha podido poner el juego al día con la web; se reintentará. ", "Could not bring the game up to date with the website; will retry. ") + Explain(e), Bad);
                await Task.Delay(15000);
            }
            _syncing = false;
        }

        private void ShowSync(SyncState state)
        {
            string money = $"{_state["money"]:N0}", news = _passed ? T.L("Examen del CAP aprobado. ", "CPC exam passed. ") : "";
            if (state == SyncState.Waiting) Set(_save, T.L("Hay cambios en la web. Pasarán a ETS2 cuando termines el trabajo y estés parado.", "There are changes on the website. They will reach ETS2 once you finish the job and stop."), Muted);
            else if (state == SyncState.Working) Set(_save, news + T.L("Poniendo en ETS2 los valores de la web…", "Bringing the website values into ETS2…"), Accent);
            else if (state == SyncState.LoadByHand) Set(_save, news + T.L($"La partida está lista con {money} v€{JobNote()}, pero ETS2 no la ha cargado solo. En el juego, ve a «Cargar partida» y elige «ETS2 Economy», la más reciente.",
                $"The save is ready with v€{money}{JobNote()}, but ETS2 did not load it by itself. In the game, go to “Load Game” and choose “ETS2 Economy”, the most recent one."), Accent);
            else Set(_save, news + T.L($"ETS2 está al día con la web: {money} v€{JobNote()}.", $"ETS2 is up to date with the website: v€{money}{JobNote()}."), Good);
        }

        /// <summary>Trabajo aceptado en la web que espera en el juego.</summary>
        private string JobNote() => _job == "" ? "" : T.L($" y tu trabajo ({_job}) en «Mercado de trabajo › Trabajo rápido»", $" and your job ({_job}) under “Job Market › Quick Job”");

        /// <summary>Si lo que se acaba de enviar era la entrega del examen, enseña el resultado.</summary>
        private async Task CheckExam(WebApi api)
        {
            Apply(await Task.Run(() => api.Me()));
            if (_cap == "exam") return;
            RefreshSave();
            _passed = _cap == "owned";
            if (_passed) Set(_save, T.L("Examen del CAP aprobado. Ya puedes aceptar trabajos en la web.", "CPC exam passed. You can now accept jobs on the website."), Good);
        }

        private static string Live(TelemetryReader reader)
        {
            var d = (Dictionary<string, object>)WebApi.Json(Encoding.UTF8.GetBytes(reader.LastSample!))["data"];
            string truck = Convert.ToString(d["truck"]).Trim();
            return $"{(truck == "" ? "ETS2" : truck)}, {Convert.ToDouble(d["speed_kmh"]):0} km/h. "
                + T.L($"Eventos enviados: {reader.EventsSent}.", $"Events sent: {reader.EventsSent}.");
        }

        // --- Interfaz

        private static string Explain(Exception e) => e is ApiException a
            ? a.Status == 0 ? T.L("Sin conexión con la web. ", "Cannot reach the website. ") + a.Message
            : a.Status == 401 ? T.L("La web no reconoce el token. Crea uno nuevo.", "The website does not recognise the token. Create a new one.") : a.Message
            : e.Message;

        private static Label Status() => new Label { AutoSize = true, MaximumSize = new Size(530, 0), Margin = new Padding(3, 4, 3, 2) };

        private static void Set(Label l, string text, Color color) { l.Text = text; l.ForeColor = color; }

        private static Button MakeButton(string text, Action click)
        {
            var b = new Button { Text = text, AutoSize = true, FlatStyle = FlatStyle.Flat, BackColor = Accent, ForeColor = Color.Black, Padding = new Padding(8, 2, 8, 2), Margin = new Padding(3) };
            b.FlatAppearance.BorderSize = 0;
            b.Click += (_, _) => click();
            return b;
        }

        private static Control Row(params object[] items)
        {
            var row = new FlowLayoutPanel { AutoSize = true, WrapContents = false, Margin = new Padding(0) };
            Control? last = null;
            foreach (object o in items)
            {
                if (o is int width) { last!.Width = width; last.Margin = new Padding(3, 7, 3, 3); }
                else row.Controls.Add(last = (Control)o);
            }
            return row;
        }

        private static Control Card(string title, string help, params Control[] content)
        {
            var card = new FlowLayoutPanel { FlowDirection = FlowDirection.TopDown, WrapContents = false, AutoSize = true, MinimumSize = new Size(560, 0), BackColor = Panel, Padding = new Padding(12, 8, 12, 10), Margin = new Padding(3, 3, 3, 9) };
            card.Controls.Add(new Label { Text = title, AutoSize = true, Font = new Font("Segoe UI Semibold", 12f), Margin = new Padding(3, 0, 3, 2) });
            card.Controls.Add(new Label { Text = help, AutoSize = true, ForeColor = Muted, MaximumSize = new Size(530, 0), Margin = new Padding(3, 0, 3, 4) });
            card.Controls.AddRange(content);
            return card;
        }
    }
}
