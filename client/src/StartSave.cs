using System;
using System.Collections.Generic;
using System.Text;
using System.Text.RegularExpressions;

namespace Ets2Economy
{
    /// <summary>
    /// Partida con la que nace el perfil: sede en la residencia de la web, su dinero y sus carnets. Parte de la partida inicial del
    /// juego (def/initial_save/normal) pero con new_game: false, para que no pida la ciudad. ETS2 obliga igualmente a hacer la
    /// primera entrega, con un camión de empresa: visto en la 1.62 con esta partida.
    /// Empresas, garajes y ofertas no van: el juego los crea al cargarla, según los DLC que haya.
    /// </summary>
    public static class StartSave
    {
        private static readonly string[] Skills = { "adr", "long_dist", "heavy", "fragile", "urgent", "mechanical" };

        /// <param name="state">"state" de la API: money, skills y hq_city.</param>
        public static void Write(GameProfile profile, IDictionary<string, object> state)
        {
            string city = Convert.ToString(state["hq_city"]), money = Convert.ToInt64(state["money"]).ToString();
            if (!Regex.IsMatch(city, "^[a-z0-9_]{1,12}$")) throw new ApiException(0, "Ciudad no válida: " + city);
            string game = Encoding.UTF8.GetString(GameInstall.Resource("start_game.sii")).Replace("\r", "").Replace("{hq}", city).Replace("{money}", money);
            // PHP envía {} o [] si no hay ninguna habilidad
            var skills = state["skills"] as IDictionary<string, object>;
            foreach (string s in Skills) game = game.Replace("{" + s + "}", skills != null && skills.TryGetValue(s, out var v) ? Convert.ToInt32(v).ToString() : "0");
            string info = "SiiNunit\n{\nsave_container : _nameless.1 {\n name: \"ETS2 Economy\"\n time: 600\n file_time: " + DateTimeOffset.UtcNow.ToUnixTimeSeconds()
                + "\n version: 105\n info_version: 1\n dependencies: 0\n info_players_experience: 0\n info_unlocked_recruitments: 0\n info_unlocked_dealers: 0\n info_visited_cities: 1\n info_money_account: "
                + money + "\n info_explored_ratio: 0\n}\n\n}\n";
            var utf8 = new UTF8Encoding(false);
            GameProfiles.WriteWebSave(profile, null, utf8.GetBytes(game), utf8.GetBytes(info));
        }
    }
}
