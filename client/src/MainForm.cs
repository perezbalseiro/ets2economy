using System;
using System.Collections.Generic;
using System.Drawing;
using System.IO;
using System.Linq;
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
        private readonly TelemetryReader _telemetry = new TelemetryReader(TelemetryReader.DefaultDir);
        private readonly Timer _timer = new Timer { Interval = 5000 };
        private readonly TextBox _token = new TextBox { UseSystemPasswordChar = true };
        private readonly ComboBox _profiles = new ComboBox { DropDownStyle = ComboBoxStyle.DropDownList };
        private readonly CheckBox _send = new CheckBox { AutoSize = true };
        private readonly Label _account = Status(), _save = Status(), _plugin = Status(), _live = Status();
        private readonly Button _connect, _sync, _install;
        private WebApi? _api;
        private string _homeCity = "";
        private bool _pumping;

        public MainForm()
        {
            Text = "ETS2 Economy " + Application.ProductVersion.Split('+')[0];
            Font = new Font("Segoe UI", 9.75f);
            AutoScaleMode = AutoScaleMode.Dpi;
            AutoScaleDimensions = new SizeF(96, 96);
            BackColor = Back;
            ForeColor = Ink;
            ClientSize = new Size(600, 640);
            FormBorderStyle = FormBorderStyle.FixedSingle;
            MaximizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;

            _connect = MakeButton(T.L("Conectar", "Connect"), async () => await Connect());
            _sync = MakeButton(T.L("Traer mi estado de la web", "Get my web status"), async () => await Sync());
            _install = MakeButton(T.L("Instalar el plugin", "Install the plugin"), InstallPlugin);
            _send.Text = T.L("Enviar mis viajes a la web. Quítalo si juegas con otro perfil.", "Send my trips to the website. Untick it when playing another profile.");
            _send.Checked = _settings.SendTelemetry;
            _send.CheckedChanged += (_, _) => { _settings.SendTelemetry = _send.Checked; _settings.Save(); };
            _profiles.DropDown += (_, _) => LoadProfiles();
            _profiles.SelectedIndexChanged += (_, _) => ProfileChanged();

            var folder = MakeButton(T.L("Carpeta…", "Folder…"), ChooseRoot);
            var stack = new FlowLayoutPanel { Dock = DockStyle.Fill, FlowDirection = FlowDirection.TopDown, WrapContents = false, Padding = new Padding(14, 12, 14, 8), AutoScroll = true };
            stack.Controls.Add(Card(T.L("1. Tu cuenta", "1. Your account"),
                T.L("Crea un token en la web, en Configuración › API - Tracker, y pégalo aquí.", "Create a token on the website, under Settings › API - Tracker, and paste it here."), Row(_token, 380, _connect), _account));
            stack.Controls.Add(Card(T.L("2. De la web al juego", "2. From the website to the game"),
                T.L("Con el juego cerrado, prepara una partida nueva con tu dinero y tus carnets de la web. Tus otras partidas no se tocan.",
                    "With the game closed, prepares a new save with your money and licences from the website. Your other saves are not touched."),
                Row(_profiles, 380, folder), Row(_sync), _save));
            var licenses = new LinkLabel { Text = T.L("Licencias", "Licences"), AutoSize = true, LinkColor = Muted, Margin = new Padding(6, 0, 0, 0) };
            licenses.LinkClicked += (_, _) => MessageBox.Show(this, Encoding.UTF8.GetString(GameInstall.Resource("sdk_license.txt")), "SCS SDK");
            stack.Controls.Add(Card(T.L("3. Del juego a la web", "3. From the game to the website"),
                T.L("El plugin lee el viaje mientras conduces. Al abrir el juego, ETS2 avisará de que se usan funciones avanzadas del SDK: acéptalo.",
                    "The plugin reads your trip while you drive. When the game starts, ETS2 will warn that advanced SDK features are in use: accept it."),
                Row(_install), _plugin, _send, _live));
            stack.Controls.Add(licenses);
            Controls.Add(stack);

            _timer.Tick += async (_, _) => await Pump();
            Shown += async (_, _) =>
            {
                LoadProfiles();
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
                _settings.SetToken(token);
                if (_settings.Root == "" && me["game_profile_path"] is string p && Directory.Exists(GameProfiles.NormalizeRoot(p)))
                {
                    _settings.Root = GameProfiles.NormalizeRoot(p);
                    LoadProfiles();
                }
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
            ProfileChanged();
        }

        // --- 2. De la web al juego

        private string Root => _settings.Root != "" ? _settings.Root : GameProfiles.DefaultRoot;

        private void LoadProfiles()
        {
            string selected = (_profiles.SelectedItem as GameProfile)?.Folder ?? _settings.Profile;
            _profiles.Items.Clear();
            try { foreach (var p in GameProfiles.List(Root).Where(p => !p.Cloud)) _profiles.Items.Add(p); }
            catch (Exception e) when (e is IOException || e is UnauthorizedAccessException) { }
            _profiles.SelectedItem = _profiles.Items.Cast<GameProfile>().FirstOrDefault(p => p.Folder == selected);
            ProfileChanged();
        }

        private void ProfileChanged()
        {
            var p = _profiles.SelectedItem as GameProfile;
            _sync.Enabled = _api != null && p != null;
            if (p != null)
            {
                if (_settings.Profile != p.Folder) { _settings.Profile = p.Folder; _settings.Save(); }
                Set(_save, "", Muted);
                return;
            }
            string city = _homeCity == "" ? T.L("tu ciudad de residencia", "your home city") : _homeCity;
            Set(_save, _profiles.Items.Count == 0
                ? T.L($"No hay perfiles locales. En ETS2 crea uno sin la nube de Steam y con la sede en {city}.", $"No local profiles. In ETS2, create one without Steam Cloud and with its headquarters in {city}.")
                : T.L("Elige el perfil que creaste para ETS2 Economy.", "Choose the profile you created for ETS2 Economy."), Muted);
        }

        private void ChooseRoot()
        {
            using var d = new FolderBrowserDialog { SelectedPath = Root, Description = T.L("Carpeta «Euro Truck Simulator 2» de Documentos", "“Euro Truck Simulator 2” folder in Documents") };
            if (d.ShowDialog(this) != DialogResult.OK) return;
            _settings.Root = GameProfiles.NormalizeRoot(d.SelectedPath);
            _settings.Save();
            LoadProfiles();
        }

        private async Task Sync()
        {
            if (_api == null || !(_profiles.SelectedItem is GameProfile profile)) return;
            if (GameInstall.IsRunning()) { Set(_save, T.L("Cierra antes ETS2.", "Close ETS2 first."), Bad); return; }
            string? source = GameProfiles.LatestSave(profile);
            if (source == null)
            {
                Set(_save, T.L("Este perfil no tiene ninguna partida. Entra una vez con él en ETS2 y vuelve.", "This profile has no saves. Enter the game with it once and come back."), Bad);
                return;
            }
            _sync.Enabled = _profiles.Enabled = false;
            Set(_save, T.L("Preparando la partida…", "Preparing the save…"), Muted);
            try
            {
                var api = _api;
                string dir = await Task.Run(() => SaveSync.Run(api, profile, source));
                Set(_save, T.L($"Lista. En ETS2 pulsa Cargar y elige «ETS2 Economy» (carpeta {Path.GetFileName(dir)}).",
                    $"Ready. In ETS2 press Load and choose “ETS2 Economy” (folder {Path.GetFileName(dir)})."), Good);
            }
            catch (Exception e) { Set(_save, Explain(e), Bad); }
            _sync.Enabled = _profiles.Enabled = true;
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

        private void InstallPlugin()
        {
            if (GameInstall.IsRunning()) { Set(_plugin, T.L("Cierra antes ETS2.", "Close ETS2 first."), Bad); return; }
            if (_settings.GameDir == "")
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
        }

        private async Task Pump()
        {
            var api = _api;
            if (_pumping || (api == null && _settings.SendTelemetry)) return;
            _pumping = true;
            bool send = _settings.SendTelemetry;
            try
            {
                await Task.Run(() => _telemetry.Pump(send ? api!.SendEvents : null));
                Set(_live, !send ? T.L("Envío desactivado.", "Sending is off.") : _telemetry.LastSample == null ? T.L("Esperando al juego.", "Waiting for the game.") : Live(), send ? Good : Muted);
            }
            catch (Exception e) { Set(_live, T.L("Se reintentará: ", "Will retry: ") + Explain(e), Bad); }
            _pumping = false;
        }

        private string Live()
        {
            var d = (Dictionary<string, object>)WebApi.Json(Encoding.UTF8.GetBytes(_telemetry.LastSample!))["data"];
            string truck = Convert.ToString(d["truck"]).Trim();
            return $"{(truck == "" ? "ETS2" : truck)}, {Convert.ToDouble(d["speed_kmh"]):0} km/h. "
                + T.L($"Eventos enviados: {_telemetry.EventsSent}.", $"Events sent: {_telemetry.EventsSent}.");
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
