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
        private GameSync? _sync;
        private bool _syncing, _moneyChanged; // _moneyChanged: ETS2 ha pagado o cobrado un trabajo por su cuenta
        private SyncState _shown = SyncState.Done;
        private readonly TextBox _token = new TextBox { UseSystemPasswordChar = true };
        private readonly Label _account = Status(), _dlc = Status(), _save = Status(), _plugin = Status(), _live = Status(), _version = Status();
        private readonly Label _who = new Label { AutoSize = false, TextAlign = ContentAlignment.MiddleRight, Dock = DockStyle.Fill, AutoEllipsis = true }, _stepTitle = Status(), _stepText = Status();
        private readonly Tracker _tracker;
        private string _aids = "";
        private readonly Guide _guide = new Guide();
        private readonly GuideForm _guideForm = new GuideForm();
        private readonly IconButton _playIcon, _tachoIcon;
        private readonly MenuStrip _menu;
        private readonly Control _bar;
        private readonly FlowLayoutPanel _notices;
        private readonly Form _accountForm;
        private readonly Button _connect, _install, _download;
        private GuideStep? _step;
        private Rectangle? _gameScreen;
        private int _ticks;
        private bool _full, _opening; // _opening: se ha pulsado «Jugar» y ETS2 todavía no ha dado señales
        private WebApi? _api;
        private Dictionary<string, object> _state = new Dictionary<string, object>();
        private bool _cityMissing;
        private string _owner = "";
        private int _career;
        private string _job = ""; // trabajo aceptado en la web y sin empezar
        private bool _ownTruck; // conduce un camión suyo
        private bool _first; // el perfil todavía no se ha jugado
        private string _homeCity = "", _name = "";
        private int _playerId;
        private readonly DriveRule _rule = new DriveRule();
        private Permit _permit = new Permit();
        private string _applied = ""; // huella de la web con la que se llenó _permit
        private bool _leaving; // ETS2 se está cerrando porque ya no hay nada que conducir
        private DateTime _asked = DateTime.MinValue;
        private bool _pumping;
        private DateTime _launched = DateTime.MinValue;

        /// <param name="updated">Esta copia acaba de sustituir a una versión anterior.</param>
        public MainForm(bool updated = false)
        {
            Text = "ETS2 Economy ALPHA " + Updater.Version;
            using (var icon = new MemoryStream(GameInstall.Resource("icon.ico"))) Icon = new Icon(icon);
            Font = new Font("Segoe UI", 9.75f);
            AutoScaleMode = AutoScaleMode.Dpi;
            AutoScaleDimensions = new SizeF(96, 96);
            BackColor = Back;
            ForeColor = Ink;
            StartPosition = FormStartPosition.CenterScreen;
            KeyPreview = true;
            _tracker = new Tracker(_settings);

            _connect = MakeButton(T.L("Conectar", "Connect"), async () =>
            {
                await Connect();
                if (_api != null && _dlc.ForeColor != Bad) _accountForm!.Hide();
            });
            _install = MakeButton(T.L("Elegir la carpeta de ETS2…", "Choose the ETS2 folder…"), async () => await ChooseGame());
            _download = MakeButton(T.L("Descargar la nueva versión", "Download the new version"), () => Open(T.L("/es/panel/configuracion/api-tracker", "/en/dashboard/settings/api-tracker")));
            _download.Visible = false;
            _playIcon = new IconButton(T.L("JUGAR", "PLAY"), IconButton.Play, true);
            _playIcon.Click += async (_, _) => await Play();
            _tachoIcon = new IconButton(T.L("TACÓGRAFO", "TACHOGRAPH"), (g, r, c) => Dashboard.Symbol(g, Activity.Drive, r.X + r.Width / 2, r.Y + r.Height / 2, r.Width / 2 - 1, c), false);
            _tachoIcon.Click += (_, _) => _tracker.ToggleOverlay();
            var exit = new IconButton(T.L("SALIR", "EXIT"), IconButton.Exit, false) { Width = 124 };
            exit.Click += (_, _) => Exit();
            var tip = new ToolTip();
            tip.SetToolTip(_playIcon, T.L("Prepara la partida de la web y abre ETS2", "Prepares the website game and opens ETS2"));
            tip.SetToolTip(_tachoIcon, T.L("Pone y quita el tacógrafo sobre el juego (Ctrl+F9)", "Shows and hides the tachograph over the game (Ctrl+F9)"));

            _menu = BuildMenu();
            _accountForm = BuildAccount();
            var bar = new TableLayoutPanel { Dock = DockStyle.Top, Height = 64, ColumnCount = 4, RowCount = 1, BackColor = Panel, Padding = new Padding(10, 8, 14, 8) };
            bar.ColumnStyles.Add(new ColumnStyle(SizeType.AutoSize));
            bar.ColumnStyles.Add(new ColumnStyle(SizeType.AutoSize));
            bar.ColumnStyles.Add(new ColumnStyle(SizeType.AutoSize));
            bar.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 100));
            bar.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
            bar.Controls.Add(_playIcon, 0, 0);
            bar.Controls.Add(_tachoIcon, 1, 0);
            bar.Controls.Add(exit, 2, 0);
            bar.Controls.Add(_who, 3, 0);
            _bar = bar;
            _stepTitle.Font = new Font("Segoe UI Semibold", 13f);
            _notices = new FlowLayoutPanel { Dock = DockStyle.Top, FlowDirection = FlowDirection.TopDown, WrapContents = false, AutoSize = true, AutoSizeMode = AutoSizeMode.GrowAndShrink, Padding = new Padding(14, 8, 14, 4) };
            foreach (var c in new Control[] { _version, _download, _stepTitle, _stepText, _save, _plugin, _install, _live }) _notices.Controls.Add(c);
            // Lo último que se añade se coloca primero: menú, botonera, avisos y, en lo que queda, el tracker
            var view = new TrackerView(_tracker) { Dock = DockStyle.Fill };
            view.DoubleClick += (_, _) => FullScreen();
            Controls.Add(view);
            Controls.Add(_notices);
            Controls.Add(_bar);
            Controls.Add(_menu);
            MainMenuStrip = _menu;
            MinimumSize = new Size(640, 560);
            var area = Screen.PrimaryScreen.WorkingArea;
            ClientSize = new Size(Math.Min(1000, area.Width - 40), Math.Min(840, area.Height - 60));
            var saved = TrackerView.Numbers(_settings.TrackerBounds, 4);
            if (saved != null && TrackerView.OnScreen(new Rectangle(saved[0], saved[1], saved[2], saved[3])))
            {
                StartPosition = FormStartPosition.Manual;
                Bounds = new Rectangle(saved[0], saved[1], saved[2], saved[3]);
            }
            if (_settings.TrackerMaximized) WindowState = FormWindowState.Maximized;
            _notices.SizeChanged += (_, _) => Wrap();
            Wrap();
            KeyDown += (_, e) => { if (e.KeyCode == Keys.F11 || e.KeyCode == Keys.Escape && _full) FullScreen(); };

            _tracker.TrackerWanted += () =>
            {
                if (WindowState == FormWindowState.Minimized) WindowState = FormWindowState.Normal;
                Activate();
            };
            // Con el juego cerrado no cambia nada: basta con pintar una vez por segundo
            _tracker.Updated += () => { if (_tracker.Frame != null || _ticks % 4 == 0) view.Invalidate(); Guide(); };

            _timer.Tick += async (_, _) => { RemovePlugin(); await Pump(); };
            _syncTimer.Tick += async (_, _) => await SyncGame();
            Activated += async (_, _) => await BackFromWeb();
            _syncTimer.Start();
            Shown += async (_, _) =>
            {
                Notices();
                RefreshSave();
                RefreshPlugin();
                _token.Text = _settings.GetToken();
                _timer.Start(); // También con una versión antigua, que retira el plugin que quede
                if (!await CheckVersion(!updated)) return;
                if (_token.Text != "") await Connect();
                else ShowAccount();
                await Pump();
            };
        }

        // --- Menú y ventana

        private MenuStrip BuildMenu()
        {
            ToolStripMenuItem Item(string text, Action act)
            {
                var i = new ToolStripMenuItem(text) { ForeColor = Ink };
                i.Click += (_, _) => act();
                return i;
            }
            ToolStripMenuItem Option(string text, bool on, Action<bool> set)
            {
                var i = new ToolStripMenuItem(text) { ForeColor = Ink, CheckOnClick = true, Checked = on };
                i.CheckedChanged += (_, _) => set(i.Checked);
                return i;
            }
            var settings = new ToolStripMenuItem(T.L("Configuración", "Settings")) { ForeColor = Ink };
            settings.DropDownItems.AddRange(new ToolStripItem[]
            {
                Item(T.L("Cuenta y token…", "Account and token…"), ShowAccount),
                new ToolStripSeparator(),
                Option(T.L("Jugar con tacógrafo", "Play with the tachograph"), _settings.TachoAuto, _tracker.SetAuto),
                Option(T.L("Instrucciones sobre el juego", "Instructions over the game"), _settings.ShowGuide, on => { _settings.ShowGuide = on; _tracker.SaveSettings(); }),
                new ToolStripSeparator(),
                Item(T.L("Salir", "Exit"), Exit),
            });
            var help = new ToolStripMenuItem(T.L("Ayuda", "Help")) { ForeColor = Ink };
            help.DropDownItems.AddRange(new ToolStripItem[]
            {
                Item(T.L("Manual de uso", "User manual"), () => Open(T.L("/es/manual", "/en/manual"))),
                Item(T.L("Licencias", "Licences"), () => MessageBox.Show(this, Encoding.UTF8.GetString(GameInstall.Resource("sdk_license.txt")), "SCS SDK")),
            });
            var menu = new MenuStrip { BackColor = Back, ForeColor = Ink, Renderer = new ToolStripProfessionalRenderer(new MenuColors()), Padding = new Padding(8, 3, 0, 3) };
            menu.Items.AddRange(new ToolStripItem[] { settings, help });
            return menu;
        }

        private sealed class MenuColors : ProfessionalColorTable
        {
            public override Color MenuStripGradientBegin => Back;
            public override Color MenuStripGradientEnd => Back;
            public override Color MenuItemSelected => Color.FromArgb(44, 62, 72);
            public override Color MenuItemBorder => Color.FromArgb(44, 62, 72);
            public override Color MenuItemSelectedGradientBegin => MenuItemSelected;
            public override Color MenuItemSelectedGradientEnd => MenuItemSelected;
            public override Color MenuItemPressedGradientBegin => MainForm.Panel;
            public override Color MenuItemPressedGradientEnd => MainForm.Panel;
            public override Color MenuBorder => Color.FromArgb(44, 62, 72);
            public override Color ToolStripDropDownBackground => MainForm.Panel;
            public override Color ImageMarginGradientBegin => MainForm.Panel;
            public override Color ImageMarginGradientMiddle => MainForm.Panel;
            public override Color ImageMarginGradientEnd => MainForm.Panel;
            public override Color SeparatorDark => Color.FromArgb(70, 90, 100);
            public override Color SeparatorLight => MainForm.Panel;
            public override Color CheckBackground => Accent;
            public override Color CheckSelectedBackground => Accent;
            public override Color CheckPressedBackground => Accent;
            public override Color ButtonSelectedBorder => Accent;
        }

        /// <summary>Con la partida de la web abierta avisa: sin el programa no se cobra, y el plugin cierra el juego.</summary>
        private void Exit()
        {
            if (_tracker.Frame != null && !_tracker.OtherProfile && MessageBox.Show(this,
                T.L("ETS2 está abierto. Si sales, tendrás 3 minutos para volver a abrir el programa. Después se guardará la partida y ETS2 se cerrará. ¿Salir?", "ETS2 is open. If you exit, you have 3 minutes to open the program again. After that your game will be saved and ETS2 will close. Exit?"),
                T.L("Salir", "Exit"), MessageBoxButtons.YesNo, MessageBoxIcon.Question, MessageBoxDefaultButton.Button2) != DialogResult.Yes) return;
            Close();
        }

        private Form BuildAccount()
        {
            var f = new Form
            {
                Text = T.L("Cuenta y token", "Account and token"), Icon = Icon, Font = Font, BackColor = Back, ForeColor = Ink, AutoScaleMode = AutoScaleMode.Dpi, AutoScaleDimensions = new SizeF(96, 96),
                FormBorderStyle = FormBorderStyle.FixedDialog, MaximizeBox = false, MinimizeBox = false, ShowInTaskbar = false, StartPosition = FormStartPosition.CenterParent, ClientSize = new Size(570, 230), AcceptButton = _connect,
            };
            var stack = new FlowLayoutPanel { Dock = DockStyle.Fill, FlowDirection = FlowDirection.TopDown, WrapContents = false, Padding = new Padding(14, 12, 14, 8), AutoScroll = true };
            stack.Controls.Add(new Label { Text = T.L("Crea un token en la web, en Configuración › API - Tracker, y pégalo aquí.", "Create a token on the website, under Settings › API - Tracker, and paste it here."), AutoSize = true, ForeColor = Muted, MaximumSize = new Size(530, 0), Margin = new Padding(3, 0, 3, 4) });
            stack.Controls.Add(Row(_token, 400, _connect));
            stack.Controls.Add(_account);
            stack.Controls.Add(_dlc);
            f.Controls.Add(stack);
            // Al cerrarla se esconde: sus controles se usan también al conectar solo
            f.FormClosing += (_, e) => { if (e.CloseReason == CloseReason.UserClosing) { e.Cancel = true; f.Hide(); } };
            return f;
        }

        private void ShowAccount()
        {
            if (!_accountForm.Visible) _accountForm.Show(this);
            _accountForm.Activate();
            _token.Focus();
        }

        private void Open(string page) => Process.Start(_settings.Url.TrimEnd('/') + page)?.Dispose();

        /// <summary>Solo el tracker, a pantalla completa.</summary>
        private void FullScreen()
        {
            if (!_full) Remember();
            _full = !_full;
            _menu.Visible = _bar.Visible = _notices.Visible = !_full;
            WindowState = FormWindowState.Normal; // sin pasar por normal, maximizada no cubre la barra de tareas
            FormBorderStyle = _full ? FormBorderStyle.None : FormBorderStyle.Sizable;
            if (_full || _settings.TrackerMaximized) WindowState = FormWindowState.Maximized;
        }

        private void Remember()
        {
            if (_full) return;
            _settings.TrackerMaximized = WindowState == FormWindowState.Maximized;
            var b = WindowState == FormWindowState.Normal ? Bounds : RestoreBounds;
            _settings.TrackerBounds = $"{b.X},{b.Y},{b.Width},{b.Height}";
        }

        /// <summary>Los avisos ocupan el ancho de la ventana.</summary>
        private void Wrap()
        {
            int width = Math.Max(200, _notices.ClientSize.Width - _notices.Padding.Horizontal - 8);
            foreach (Control c in _notices.Controls) if (c is Label) c.MaximumSize = new Size(width, 0);
        }

        // --- Instrucciones

        private void Guide()
        {
            if (_ticks++ % 4 == 0) _gameScreen = _tracker.Frame != null || _opening ? GameWindow.Visible() : null;
            if (_tracker.Frame != null || DateTime.UtcNow - _launched > TimeSpan.FromMinutes(5)) _opening = false;
            if (_tracker.Frame?.Job != null && !_tracker.OtherProfile) _job = ""; // ya lo ha empezado
            // La primera entrega ya está hecha
            if (_tracker.Frame != null && !_tracker.OtherProfile && _tracker.Frame.Ended > 0) _first = false;
            _step = _profile == null ? null : _guide.Now(_tracker.Frame, _tracker.OtherProfile, _tracker.Finished, _tracker.Cancelled, _tracker.Status, _settings.TachoAuto,
                new GuideInfo { Profile = _profile.Name, Job = _job, OwnTruck = _ownTruck, First = _first, Launching = _opening, Sync = _sync?.State ?? SyncState.Done, Rule = _rule.Now, EmptyTo = _permit.EmptyTo });
            _guideForm.Tell(_settings.ShowGuide ? _step : null, _gameScreen, _tracker.Frame == null || _tracker.Frame.Paused || _tracker.Frame.GameTime == 0, DateTime.UtcNow);
            _tachoIcon.On = _tracker.OverlayVisible;
            Notices();
        }

        /// <summary>Encima del tracker solo está lo que hay que hacer ahora y lo que falla.</summary>
        private void Notices()
        {
            static bool Matters(Label l) => l.Text != "" && (l.ForeColor == Bad || l.ForeColor == Accent);
            void Show(Control c, bool on) { if ((bool?)c.Tag != on) { c.Tag = on; c.Visible = on; } }
            void Write(Label l, string text) { if (l.Text != text) l.Text = text; }
            if (_step != null)
            {
                Write(_stepTitle, _step.Title);
                Write(_stepText, _step.Text);
                _stepTitle.ForeColor = _step.Urgent ? Bad : Accent;
            }
            Show(_stepTitle, _step != null);
            Show(_stepText, _step != null);
            Show(_version, Matters(_version));
            Show(_save, _save.Text != "" && (_step == null || _save.ForeColor == Bad));
            Show(_plugin, _settings.GameDir == "" || Matters(_plugin));
            Show(_install, _settings.GameDir == "");
            Show(_live, Matters(_live));
            Write(_who, _account.ForeColor == Good ? $"{_name}\n{_state["money"]:N0} v€, {_homeCity}" : _account.Text == "" ? T.L("Sin conectar", "Not connected") : _account.Text);
            _who.ForeColor = _account.ForeColor == Good ? Ink : _account.ForeColor;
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

        protected override void OnFormClosing(FormClosingEventArgs e)
        {
            Remember();
            _tracker.SaveSettings();
            base.OnFormClosing(e);
        }

        protected override void OnFormClosed(FormClosedEventArgs e)
        {
            _guideForm.Dispose();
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

            _connect.Enabled = _playIcon.Enabled = false;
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
            _connect.Enabled = false;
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
            _permit = Permit.Read(me);
            _applied = Convert.ToString(me["sync"]);
            _state = (Dictionary<string, object>)me["state"];
            _homeCity = Convert.ToString(me["residence_name"]);
            _name = Convert.ToString(me["display_name"]);
            _ownTruck = me.TryGetValue("own_truck", out var own) && own is true;
            _job = me.TryGetValue("job", out var j) && j is Dictionary<string, object> job && !(job["started"] is true)
                ? T.L($"{job["cargo"]}, {job["from"]} - {job["to"]}", $"{job["cargo_en"]}, {job["from_en"]} - {job["to_en"]}") : "";
            Set(_account, T.L($"Conectado como {_name}. Saldo {_state["money"]:N0} v€, residencia en {_homeCity}.",
                $"Connected as {_name}. Balance v€{_state["money"]:N0}, home in {_homeCity}."), Good);
        }

        /// <summary>Al conectar, la web recibe los DLC instalados para ofrecer solo zonas y vehículos que el jugador tiene.</summary>
        private async Task SendDlcs()
        {
            var api = _api;
            if (api == null) { Set(_dlc, "", Muted); return; }
            string game = _settings.GameDir;
            if (game == "") { Set(_dlc, T.L("Para detectar tus DLC necesito la carpeta del juego: elígela en la ventana principal.", "To detect your DLCs, the game folder is needed: choose it in the main window."), Muted); return; }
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
                    _playIcon.Enabled = false;
                    Set(_save, T.L("Cierra ETS2 y vuelve a pulsar «Conectar».", "Close ETS2 and press “Connect” again."), Bad);
                    return;
                }
                try
                {
                    if (GameProfiles.Retire(GameProfiles.Home, _playerId, _career)) TelemetryReader.Discard(TelemetryReader.DefaultDir);
                    _profile = GameProfiles.Ensure(GameProfiles.Home, GameProfiles.UserRoot, _owner, _name, out _);
                    _telemetry = new TelemetryReader(TelemetryReader.DefaultDir, _profile.Name);
                    _tracker.UseProfile(_profile.Name, _owner);
                    var api = _api;
                    var profile = _profile;
                    _sync = new GameSync(GameProfiles.Home, profile, GameInstall.IsRunning(), GameSync.Press, save => SaveSync.Run(api, profile, save, true), GameInstall.Close);
                    if (GameProfiles.LatestSave(_profile) == null && !_cityMissing) StartSave.Write(_profile, _state);
                    _first = !GameProfiles.Played(_profile);
                }
                catch (Exception e) when (e is IOException || e is UnauthorizedAccessException || e is ApiException)
                {
                    _profile = null;
                    _playIcon.Enabled = false;
                    Set(_save, Explain(e), Bad);
                    return;
                }
            }
            RefreshSave();
        }

        private void RefreshSave()
        {
            _playIcon.Enabled = _profile != null && !_cityMissing;
            if (_profile == null) Set(_save, T.L("Conecta tu cuenta en Configuración › Cuenta y token.", "Connect your account under Settings › Account and token."), Muted);
            else if (_cityMissing) Set(_save, T.L($"Tu residencia es {_homeCity} y no tienes instalado el DLC de esa ciudad: ETS2 no puede empezar ahí.",
                $"Your home is {_homeCity} and the DLC for that city is not installed: ETS2 cannot start there."), Bad);
            else if (!_permit.Any) Set(_save, NoJob(), Accent);
            else
            {
                string text = _first ? T.L($"Todo listo: empiezas en {_homeCity}. Pulsa JUGAR.", $"All set: you start in {_homeCity}. Press PLAY.") : T.L("Todo listo. Pulsa JUGAR.", "All set. Press PLAY.");
                if (_first) text += T.L(" El garaje que tienes ahí es cedido, no tuyo: ETS2 obliga a tener uno.", " The garage you have there is on loan, not yours: ETS2 requires one.");
                Set(_save, text, Good);
            }
        }

        private static string NoJob() => T.L("Acepta un trabajo en la Bolsa de trabajo de la web y pulsa JUGAR.", "Accept a job on the website Job board and press PLAY.");

        /// <summary>Al volver de la web a la ventana, mira si ya ha elegido qué conducir.</summary>
        private async Task BackFromWeb()
        {
            var api = _api;
            if (api == null || _profile == null || _tracker.Frame != null || _syncing || _opening || !_playIcon.Enabled || DateTime.UtcNow - _asked < TimeSpan.FromSeconds(5)) return;
            _asked = DateTime.UtcNow;
            try
            {
                var me = await Task.Run(() => api.Me());
                if (_api != api || _opening || !_playIcon.Enabled) return; // ya se ha pulsado «Jugar»
                Apply(me);
                RefreshSave();
            }
            catch (ApiException) { /* se volverá a preguntar al pulsar «Jugar» */ }
        }

        private async Task Play()
        {
            if (_api == null || _profile == null) return;
            if (GameInstall.IsRunning()) { Set(_save, T.L("ETS2 ya está abierto. Ciérralo y vuelve a pulsar «Jugar».", "ETS2 is already open. Close it and press “Play” again."), Bad); return; }
            RefreshPlugin(); // Steam puede haberlo movido a otra biblioteca con el programa abierto
            if (_settings.GameDir == "") { Set(_plugin, NoGame(), Bad); return; }
            _playIcon.Enabled = _connect.Enabled = false;
            // El programa puede llevar días abierto
            if (!await CheckVersion(true)) return;
            // Desde que se conectó, el jugador puede haber comprado algo o reiniciado la cuenta en la web
            await Connect();
            var api = _api;
            var profile = _profile;
            if (api == null || profile == null || _cityMissing) return;
            if (!_permit.Any)
            {
                Set(_save, NoJob(), Accent);
                Open(T.L("/es/panel/trabajos", "/en/dashboard/jobs"));
                return;
            }
            _playIcon.Enabled = _connect.Enabled = false;
            Set(_save, T.L("Preparando la partida…", "Preparing the save…"), Muted);
            try
            {
                string source = GameProfiles.LatestSave(profile)!;
                await Task.Run(() => SaveSync.Run(api, profile, source));
                GameMod.Install(GameProfiles.Home, profile, _name, GameInstall.Resource("mod.scs"));
                DrivingAids.Remove(GameProfiles.Home, profile);
                GameInstall.InstallPlugin(_settings.GameDir);
                _launched = DateTime.UtcNow;
                GameInstall.Launch(GameProfiles.Home);
                _opening = true;
                Set(_save, T.L("Abriendo ETS2…", "Opening ETS2…"), Accent);
            }
            catch (Exception e)
            {
                Set(_save, Explain(e), Bad);
                _launched = DateTime.MinValue;
                RemovePlugin();
            }
            _playIcon.Enabled = _connect.Enabled = true;
        }

        // --- 3. Del juego a la web

        private void RefreshPlugin()
        {
            if (_settings.GameDir == "" || !GameInstall.IsGame(_settings.GameDir)) _settings.GameDir = GameInstall.Find() ?? "";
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
                int ended = reader.JobsEnded;
                var profile = _profile;
                // Mirar los procesos y los ficheros del juego también va aparte: aquí pararía la ventana y el tacógrafo un momento
                var (running, web, aids) = await Task.Run(() =>
                {
                    reader.Pump(api.SendEvents);
                    bool on = GameInstall.IsRunning();
                    bool ours = on && GameInstall.IsWebGame(GameProfiles.Home);
                    return (on, ours, ours && profile != null ? string.Join(", ", DrivingAids.Active(GameProfiles.Home, profile)) : "");
                });
                if (reader.JobsEnded > ended) _moneyChanged = true;
                if (running && !web) Set(_live, T.L("ETS2 está abierto con tus partidas normales: no se envía nada a la web. Para jugar con la web, ciérralo y pulsa «Jugar».",
                    "ETS2 is open with your normal games: nothing is sent to the website. To play with the website, close it and press “Play”."), Accent);
                else if (reader.OtherProfile) Set(_live, T.L("Estás jugando sin el perfil de la web: ese viaje no se envía. Abre ETS2 con «Jugar».", "You are playing without the website profile: that trip is not sent. Open ETS2 with “Play”."), Muted);
                else if (reader.LastSample == null) Set(_live, T.L("Esperando al juego.", "Waiting for the game."), Muted);
                else if (Aids(aids)) Set(_live, T.L($"Hay ayudas del juego activadas: {aids}. Desactívalas, o cierra ETS2 y pulsa «Jugar» para que el programa las quite.",
                    $"Some driving aids are on: {aids}. Turn them off, or close ETS2 and press “Play” so the program removes them."), Bad);
                else Set(_live, Live(reader), Good);
            }
            catch (Exception e) { Set(_live, T.L("Se reintentará: ", "Will retry: ") + Explain(e), Bad); }
            _pumping = false;
        }

        /// <summary>¿Hay ayudas del juego activadas? Al aparecer una nueva, avisa también el tacógrafo.</summary>
        private bool Aids(string aids)
        {
            if (aids != "" && aids != _aids) _tracker.WarnAids();
            _aids = aids;
            return aids != "";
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
                var frame = _tracker.Frame;
                if (frame != null && frame.Profile != profile.Name) frame = null;
                // Lo que se puede conducir cambia en la web: al cobrar, aceptar otro trabajo o renunciar a él
                if (frame != null && api.Sync != "" && api.Sync != _applied) Apply(await Task.Run(() => api.Me()));
                _rule.Step(frame, _permit, DateTime.UtcNow);
                bool leave = _rule.Leave, atOnce = _rule.Astray;
                bool needed = frame != null && api.Sync != "" && (_moneyChanged || api.Sync != GameProfiles.Applied(profile));
                if (await Task.Run(() => sync.Step(frame, needed, leave, atOnce)))
                {
                    _moneyChanged = false;
                    Apply(await Task.Run(() => api.Me()));
                }
                if (frame != null && sync.State != _shown) ShowSync(sync.State);
                if (sync.State == SyncState.Leaving) _leaving = true;
                else if (frame != null) _leaving = false;
                else if (_leaving)
                {
                    _leaving = false;
                    RefreshSave();
                    if (WindowState == FormWindowState.Minimized) WindowState = FormWindowState.Normal;
                    Activate();
                }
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
            string money = $"{_state["money"]:N0}";
            if (state == SyncState.Waiting) Set(_save, T.L("Hay cambios en la web. Pasarán a ETS2 cuando termines el trabajo y estés parado.", "There are changes on the website. They will reach ETS2 once you finish the job and stop."), Muted);
            else if (state == SyncState.Working) Set(_save, T.L("Poniendo en ETS2 los valores de la web…", "Bringing the website values into ETS2…"), Accent);
            else if (state == SyncState.Leaving) Set(_save, T.L("Guardando la partida para cerrar ETS2…", "Saving the game to close ETS2…"), Accent);
            else if (state == SyncState.LoadByHand) Set(_save, T.L($"La partida está lista con {money} v€{JobNote()}, pero ETS2 no la ha cargado solo. En el juego, ve a «Cargar partida» y elige «ETS2 Economy», la más reciente.",
                $"The save is ready with v€{money}{JobNote()}, but ETS2 did not load it by itself. In the game, go to “Load Game” and choose “ETS2 Economy”, the most recent one."), Accent);
            else Set(_save, T.L($"ETS2 está al día con la web: {money} v€{JobNote()}.", $"ETS2 is up to date with the website: v€{money}{JobNote()}."), Good);
        }

        /// <summary>Trabajo aceptado en la web que espera en el juego.</summary>
        private string JobNote() => _job == "" ? "" : T.L($" y tu trabajo ({_job}) en «{GuideInfo.Market(_ownTruck)}»", $" and your job ({_job}) under “{GuideInfo.Market(_ownTruck)}”");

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
    }

    /// <summary>Botón grande con dibujo.</summary>
    public sealed class IconButton : Button
    {
        private readonly Action<Graphics, RectangleF, Color> _icon;
        private readonly bool _main;
        private bool _on;

        public IconButton(string text, Action<Graphics, RectangleF, Color> icon, bool main)
        {
            _icon = icon;
            _main = main;
            Text = text;
            Font = new Font("Segoe UI Semibold", 12f);
            Size = new Size(main ? 140 : 178, 46);
            Margin = new Padding(0, 0, 10, 0);
            FlatStyle = FlatStyle.Flat;
            Cursor = Cursors.Hand;
        }

        /// <summary>Encendido: lo que abre está a la vista.</summary>
        public bool On { get => _on; set { if (_on != value) { _on = value; Invalidate(); } } }

        public static void Play(Graphics g, RectangleF r, Color color)
        {
            using var b = new SolidBrush(color);
            g.FillPolygon(b, new[] { new PointF(r.X + r.Width * 0.15f, r.Y), new PointF(r.Right, r.Y + r.Height / 2), new PointF(r.X + r.Width * 0.15f, r.Bottom) });
        }

        /// <summary>Puerta con una flecha hacia fuera.</summary>
        public static void Exit(Graphics g, RectangleF r, Color color)
        {
            using var p = new Pen(color, r.Width / 9);
            float x = r.X, y = r.Y, w = r.Width, h = r.Height;
            g.DrawLines(p, new[] { new PointF(x + w * 0.55f, y + h * 0.08f), new PointF(x + w * 0.08f, y + h * 0.08f), new PointF(x + w * 0.08f, y + h * 0.92f), new PointF(x + w * 0.55f, y + h * 0.92f) });
            g.DrawLine(p, x + w * 0.35f, y + h / 2, x + w * 0.92f, y + h / 2);
            g.DrawLines(p, new[] { new PointF(x + w * 0.7f, y + h * 0.27f), new PointF(x + w * 0.94f, y + h / 2), new PointF(x + w * 0.7f, y + h * 0.73f) });
        }

        protected override void OnPaint(PaintEventArgs e)
        {
            var g = e.Graphics;
            g.Clear(Parent?.BackColor ?? BackColor);
            g.SmoothingMode = System.Drawing.Drawing2D.SmoothingMode.AntiAlias;
            bool over = ClientRectangle.Contains(PointToClient(MousePosition));
            bool full = Enabled && (_main || _on);
            Color back = !Enabled ? Color.FromArgb(38, 52, 60) : full ? Dashboard.Accent : Color.FromArgb(44, 62, 72), ink = !Enabled ? Color.FromArgb(120, 138, 148) : full ? Color.Black : Color.FromArgb(232, 240, 243);
            if (Enabled && over) back = ControlPaint.Light(back, 0.3f);
            float h = Height, icon = h * 0.46f;
            using (var b = new SolidBrush(back)) using (var p = Dashboard.Round(new RectangleF(0, 0, Width - 1, h - 1), h * 0.17f)) g.FillPath(b, p);
            if (Focused && ShowFocusCues) using (var pen = new Pen(Color.White)) using (var p = Dashboard.Round(new RectangleF(2, 2, Width - 5, h - 5), h * 0.14f)) g.DrawPath(pen, p);
            _icon(g, new RectangleF(h * 0.34f, (h - icon) / 2, icon, icon), ink);
            TextRenderer.DrawText(g, Text, Font, new Rectangle((int)(h * 0.34f + icon), 0, (int)(Width - h * 0.34f - icon), Height), ink, TextFormatFlags.HorizontalCenter | TextFormatFlags.VerticalCenter | TextFormatFlags.SingleLine);
        }
    }
}
