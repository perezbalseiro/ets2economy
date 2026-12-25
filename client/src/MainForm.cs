using System;
using System.Collections.Generic;
using System.Drawing;
using System.IO;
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
        private readonly Timer _timer = new Timer { Interval = 5000 };
        private readonly TextBox _token = new TextBox { UseSystemPasswordChar = true };
        private readonly Label _account = Status(), _dlc = Status(), _save = Status(), _plugin = Status(), _live = Status();
        private readonly Button _connect, _play, _sync, _install;
        private WebApi? _api;
        private string _homeCity = "", _name = "", _userRoot = GameProfiles.UserRoot;
        private int _playerId;
        private bool _pumping;

        public MainForm()
        {
            Text = "ETS2 Economy " + Application.ProductVersion.Split('+')[0];
            Font = new Font("Segoe UI", 9.75f);
            AutoScaleMode = AutoScaleMode.Dpi;
            AutoScaleDimensions = new SizeF(96, 96);
            BackColor = Back;
            ForeColor = Ink;
            ClientSize = new Size(600, 690);
            FormBorderStyle = FormBorderStyle.FixedSingle;
            MaximizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;

            _connect = MakeButton(T.L("Conectar", "Connect"), async () => await Connect());
            _sync = MakeButton(T.L("Traer mi estado de la web", "Get my web status"), async () => await Sync());
            _install = MakeButton(T.L("Instalar el plugin", "Install the plugin"), async () => await InstallPlugin());
            _play = MakeButton(T.L("Jugar", "Play"), Play);
            var stack = new FlowLayoutPanel { Dock = DockStyle.Fill, FlowDirection = FlowDirection.TopDown, WrapContents = false, Padding = new Padding(14, 12, 14, 8), AutoScroll = true };
            stack.Controls.Add(Card(T.L("1. Tu cuenta", "1. Your account"),
                T.L("Crea un token en la web, en Configuración › API - Tracker, y pégalo aquí.", "Create a token on the website, under Settings › API - Tracker, and paste it here."), Row(_token, 380, _connect), _account, _dlc));
            stack.Controls.Add(Card(T.L("2. De la web al juego", "2. From the website to the game"),
                T.L("«Jugar» abre ETS2 con un perfil solo para la web, guardado aparte de los tuyos. Ahí se prepara la partida con tu dinero y tus carnets.",
                    "“Play” opens ETS2 with a profile just for the website, kept apart from yours. Your money and licences go into a save there."),
                Row(_play, _sync), _save));
            var licenses = new LinkLabel { Text = T.L("Licencias", "Licences"), AutoSize = true, LinkColor = Muted, Margin = new Padding(6, 0, 0, 0) };
            licenses.LinkClicked += (_, _) => MessageBox.Show(this, Encoding.UTF8.GetString(GameInstall.Resource("sdk_license.txt")), "SCS SDK");
            stack.Controls.Add(Card(T.L("3. Del juego a la web", "3. From the game to the website"),
                T.L("El plugin lee el viaje mientras conduces, solo con el perfil de la web. Al abrir el juego, ETS2 avisará de que se usan funciones avanzadas del SDK: acéptalo.",
                    "The plugin reads your trip while you drive, only with the website profile. When the game starts, ETS2 will warn that advanced SDK features are in use: accept it."),
                Row(_install), _plugin, _live));
            stack.Controls.Add(licenses);
            Controls.Add(stack);

            _timer.Tick += async (_, _) => await Pump();
            Shown += async (_, _) =>
            {
                RefreshSave();
                RefreshPlugin();
                _token.Text = _settings.GetToken();
                if (_token.Text != "") await Connect();
                _timer.Start();
                await Pump();
            };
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
                var state = (Dictionary<string, object>)me["state"];
                _api = api;
                _homeCity = Convert.ToString(me["residence_name"]);
                _name = Convert.ToString(me["display_name"]);
                _playerId = Convert.ToInt32(me["player_id"]);
                _settings.SetToken(token);
                _userRoot = me["game_profile_path"] is string p && Directory.Exists(GameProfiles.NormalizeRoot(p)) ? GameProfiles.NormalizeRoot(p) : GameProfiles.UserRoot;
                _settings.Save();
                Set(_account, T.L($"Conectado como {me["display_name"]}. Saldo {state["money"]:N0} v€, residencia en {_homeCity}.",
                    $"Connected as {me["display_name"]}. Balance v€{state["money"]:N0}, home in {_homeCity}."), Good);
            }
            catch (Exception e)
            {
                _api = null;
                Set(_account, Explain(e), Bad);
            }
            _connect.Enabled = true;
            PrepareProfile();
            await SendDlcs();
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
            if (_api != null)
            {
                if (GameInstall.IsRunning() && !Directory.Exists(GameProfiles.Home))
                {
                    // El perfil de la versión 0.1 se copia de Documentos: no puede estar a medio guardar
                    _play.Enabled = _sync.Enabled = false;
                    Set(_save, T.L("Cierra ETS2 y vuelve a pulsar «Conectar».", "Close ETS2 and press “Connect” again."), Bad);
                    return;
                }
                try
                {
                    _profile = GameProfiles.Ensure(GameProfiles.Home, _userRoot, _playerId, _name, out _);
                    _telemetry = new TelemetryReader(TelemetryReader.DefaultDir, _profile.Name);
                }
                catch (Exception e) when (e is IOException || e is UnauthorizedAccessException)
                {
                    _play.Enabled = _sync.Enabled = false;
                    Set(_save, Explain(e), Bad);
                    return;
                }
            }
            RefreshSave();
        }

        private void Play()
        {
            if (GameInstall.IsRunning()) { Set(_save, T.L("ETS2 ya está abierto. Ciérralo y vuelve a pulsar «Jugar».", "ETS2 is already open. Close it and press “Play” again."), Bad); return; }
            try { GameInstall.Launch(GameProfiles.Home); }
            catch (Exception e) { Set(_save, Explain(e), Bad); }
        }

        private void RefreshSave()
        {
            _play.Enabled = _sync.Enabled = _profile != null;
            if (_profile == null) Set(_save, T.L("Conecta primero tu cuenta.", "Connect your account first."), Muted);
            else if (GameProfiles.LatestSave(_profile) == null) Set(_save, NoSave(), Accent);
            else Set(_save, T.L($"Perfil «{_profile.Name}» listo.", $"Profile “{_profile.Name}” ready."), Good);
        }

        // Es el paso siguiente, no un error: nunca en rojo
        private string NoSave() => T.L(
            $"Perfil «{_profile!.Name}» creado. Ahora te toca a ti:\n1. Pulsa «{_play.Text}» y entra con ese perfil.\n2. Pon la sede en {_homeCity} y, cuando estés dentro, cierra el juego.\n3. Vuelve aquí y pulsa «{_sync.Text}».",
            $"Profile “{_profile!.Name}” created. Your turn now:\n1. Press “{_play.Text}” and open that profile.\n2. Set the headquarters in {_homeCity} and, once inside, close the game.\n3. Come back here and press “{_sync.Text}”.");

        private async Task Sync()
        {
            var profile = _profile;
            if (_api == null || profile == null) return;
            if (GameInstall.IsRunning()) { Set(_save, T.L("Cierra antes ETS2.", "Close ETS2 first."), Bad); return; }
            string? source = GameProfiles.LatestSave(profile);
            if (source == null)
            {
                Set(_save, NoSave(), Accent);
                return;
            }
            _play.Enabled = _sync.Enabled = false;
            Set(_save, T.L("Preparando la partida…", "Preparing the save…"), Muted);
            try
            {
                var api = _api;
                string dir = await Task.Run(() => SaveSync.Run(api, profile, source));
                Set(_save, T.L($"Lista. Pulsa «{_play.Text}», entra con el perfil «{profile.Name}», pulsa Cargar y elige «ETS2 Economy» (carpeta {Path.GetFileName(dir)}).",
                    $"Ready. Press “{_play.Text}”, open the “{profile.Name}” profile, press Load and choose “ETS2 Economy” (folder {Path.GetFileName(dir)})."), Good);
            }
            catch (Exception e) { Set(_save, Explain(e), Bad); }
            _play.Enabled = _sync.Enabled = true;
        }

        // --- 3. Del juego a la web

        private void RefreshPlugin()
        {
            try
            {
                if (_settings.GameDir == "" || !GameInstall.IsGame(_settings.GameDir)) _settings.GameDir = GameInstall.Find() ?? "";
                bool? state = _settings.GameDir == "" ? null : GameInstall.PluginState(_settings.GameDir);
                _install.Text = state == true ? T.L("Quitar el plugin", "Remove the plugin") : state == false ? T.L("Actualizar el plugin", "Update the plugin") : T.L("Instalar el plugin", "Install the plugin");
                Set(_plugin, _settings.GameDir == "" ? T.L("No encuentro ETS2: al pulsar te pediré su carpeta.", "ETS2 not found: you will be asked for its folder.")
                    : state == true ? T.L("Plugin instalado.", "Plugin installed.") : T.L("Plugin sin instalar.", "Plugin not installed."), state == true ? Good : Muted);
            }
            catch (Exception e) { Set(_plugin, Explain(e), Bad); }
        }

        private async Task InstallPlugin()
        {
            if (GameInstall.IsRunning()) { Set(_plugin, T.L("Cierra antes ETS2.", "Close ETS2 first."), Bad); return; }
            bool chosen = _settings.GameDir == "";
            if (chosen)
            {
                using var d = new FolderBrowserDialog { Description = T.L("Carpeta donde está instalado Euro Truck Simulator 2", "Folder where Euro Truck Simulator 2 is installed") };
                if (d.ShowDialog(this) != DialogResult.OK) return;
                if (!GameInstall.IsGame(d.SelectedPath)) { Set(_plugin, T.L("En esa carpeta no está el juego.", "The game is not in that folder."), Bad); return; }
                _settings.GameDir = d.SelectedPath;
            }
            try
            {
                if (GameInstall.PluginState(_settings.GameDir) == true) GameInstall.RemovePlugin(_settings.GameDir);
                else GameInstall.InstallPlugin(_settings.GameDir);
                _settings.Save();
            }
            catch (Exception e) { Set(_plugin, Explain(e), Bad); return; }
            RefreshPlugin();
            if (chosen) await SendDlcs();
        }

        private async Task Pump()
        {
            var api = _api;
            var reader = _telemetry;
            if (_pumping || api == null || reader == null) return;
            _pumping = true;
            try
            {
                await Task.Run(() => reader.Pump(api.SendEvents));
                if (reader.OtherProfile) Set(_live, T.L("Estás jugando sin el perfil de la web: ese viaje no se envía. Abre ETS2 con «Jugar».", "You are playing without the website profile: that trip is not sent. Open ETS2 with “Play”."), Muted);
                else if (reader.LastSample == null) Set(_live, T.L("Esperando al juego.", "Waiting for the game."), Muted);
                else Set(_live, Live(reader), Good);
            }
            catch (Exception e) { Set(_live, T.L("Se reintentará: ", "Will retry: ") + Explain(e), Bad); }
            _pumping = false;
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
