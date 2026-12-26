using System;

namespace Ets2Economy
{
    /// <summary>Una instrucción: qué hacer ahora en el juego.</summary>
    public sealed class GuideStep
    {
        /// <summary>Al cambiar, la instrucción vuelve a salir sobre el juego.</summary>
        public string Key = "";
        public string Title = "", Text = "";
        /// <summary>Segundos sobre el juego. En la ventana del programa se queda mientras valga. 0: también sobre el juego.</summary>
        public int Seconds = 12;
        public bool Urgent;
    }

    /// <summary>Lo que sabe el programa y no el juego.</summary>
    public sealed class GuideInfo
    {
        public string Profile = "";
        /// <summary>Trabajo aceptado en la web y sin empezar.</summary>
        public string Job = "";
        /// <summary>Conduce un camión suyo: «Trabajo rápido» presta siempre el de la empresa, así que el trabajo está en otro mercado.</summary>
        public bool OwnTruck;
        /// <summary>El perfil no se ha jugado: ETS2 obliga a una primera entrega.</summary>
        public bool First;
        /// <summary>Se ha pulsado «Jugar» y ETS2 está abierto o abriéndose.</summary>
        public bool Launching;
        public SyncState Sync = SyncState.Done;
        public Rule Rule = Rule.Fine;
        /// <summary>Destino del viaje sin carga autorizado en la web.</summary>
        public string EmptyTo = "";

        /// <summary>Menú de ETS2 donde espera el trabajo aceptado en la web.</summary>
        public static string Market(bool ownTruck) => T.L("Mercado de trabajo › ", "Job Market › ") + (ownTruck ? T.L("Mercado de transportes", "Freight Market") : T.L("Trabajo rápido", "Quick Job"));
    }

    /// <summary>Decide la instrucción de cada momento. Los nombres de los menús son los de ETS2.</summary>
    public sealed class Guide
    {
        private bool _resting;

        /// <param name="tacho">Se juega con tacógrafo: avisa también de pausas y descansos.</param>
        /// <returns>null si no hay nada que decir</returns>
        public GuideStep? Now(LiveFrame? f, bool otherProfile, LiveDelivery? finished, bool cancelled, TachoStatus s, bool tacho, GuideInfo i)
        {
            if (f == null && !i.Launching) return null;
            if (f == null || f.GameTime == 0 && f.Job == null) return new GuideStep
            {
                Key = "open", Seconds = 25, Title = T.L("Entra en tu partida", "Enter your game"),
                Text = T.L($"1. Acepta el aviso de funciones avanzadas del SDK.\n2. Arriba a la derecha tiene que poner «{i.Profile}». Si no, elígelo en «Cambiar trayectoria».\n3. Pulsa «{(i.First ? "Iniciar" : "Continuar")} trayectoria».",
                    $"1. Accept the notice about advanced SDK features.\n2. The top right corner must say “{i.Profile}”. If not, choose it in “Change Career”.\n3. Press “{(i.First ? "Start" : "Continue")} Career”."),
            };
            if (otherProfile) return new GuideStep
            {
                Key = "other", Seconds = 20, Urgent = true, Title = T.L("Esta no es tu partida de la web", "This is not your website game"),
                Text = T.L($"Vuelve al menú principal y elige «{i.Profile}» en «Cambiar trayectoria».", $"Go back to the main menu and choose “{i.Profile}” in “Change Career”."),
            };
            if (i.Sync == SyncState.Working) return new GuideStep
            {
                Key = "sync", Seconds = 0, Title = T.L("Espera un momento", "Wait a moment"),
                Text = T.L("Estamos pasando a ETS2 tu dinero y tus trabajos de la web. La partida se cargará sola.", "Your money and jobs are being brought from the website into ETS2. The game will load by itself."),
            };
            if (i.Sync == SyncState.LoadByHand) return new GuideStep
            {
                Key = "load", Seconds = 30, Urgent = true, Title = T.L("Carga tu partida", "Load your game"),
                Text = T.L("Ve a «Cargar partida» y elige «ETS2 Economy», la más reciente.", "Go to “Load Game” and choose “ETS2 Economy”, the most recent one."),
            };
            if (finished != null || i.Rule == Rule.Delivered) return new GuideStep
            {
                Key = "done", Seconds = 25, Title = T.L("Trabajo terminado", "Job finished"),
                Text = T.L("Pulsa «Continuar». En cuanto se guarde la partida, ETS2 se cerrará solo. La web te paga: elige allí tu siguiente trabajo.", "Press “Continue”. As soon as the game is saved, ETS2 will close by itself. The website pays you: choose your next job there."),
            };
            if (i.Rule == Rule.Arrived) return new GuideStep
            {
                Key = "arrived", Seconds = 0, Title = T.L("Has llegado", "You have arrived"),
                Text = T.L("Para el camión donde puedas: se guardará la partida y ETS2 se cerrará solo. Sigue en la web.", "Stop the truck where you can: your game will be saved and ETS2 will close by itself. Carry on at the website."),
            };
            if (i.Rule == Rule.Nothing) return new GuideStep
            {
                Key = "nothing", Seconds = 25, Urgent = true, Title = T.L("No tienes ningún trabajo", "You have no job"),
                Text = T.L("A ETS2 solo se entra para conducir: se cerrará en unos segundos. Acepta un trabajo en la web y vuelve a pulsar JUGAR.", "ETS2 is only for driving: it will close in a few seconds. Accept a job on the website and press PLAY again."),
            };
            if (i.Rule == Rule.WrongJob) return new GuideStep
            {
                Key = "wrong", Seconds = 0, Urgent = true, Title = T.L("Este trabajo no es de la web", "This job is not from the website"),
                Text = T.L("No se cobra. Cancélalo en «Mercado de trabajo» y coge el que aceptaste en la web. Si sigues conduciendo, ETS2 se cerrará.", "It is not paid. Cancel it in “Job Market” and take the one you accepted on the website. If you keep driving, ETS2 will close."),
            };
            if (i.Rule == Rule.TakeJob) return new GuideStep
            {
                Key = "astray", Seconds = 0, Urgent = true, Title = T.L("Primero coge tu trabajo", "Take your job first"),
                Text = T.L($"Está en «{GuideInfo.Market(i.OwnTruck)}». Si sigues conduciendo sin él, ETS2 se cerrará.", $"It is under “{GuideInfo.Market(i.OwnTruck)}”. If you keep driving without it, ETS2 will close."),
            };
            if (cancelled) return new GuideStep
            {
                Key = "cancelled", Title = T.L("Trabajo cancelado", "Job cancelled"),
                Text = T.L("Para el camión: en unos segundos la partida se pone al día y podrás volver a cogerlo. Para dejarlo del todo, renuncia a él en la web.", "Stop the truck: in a few seconds the game catches up and you can take it again. To drop it for good, give it up on the website."),
            };

            // La pausa ha terminado cuando deja de haber conducción que compensar
            bool rested = _resting && s.Activity == Activity.Rest && s.Continuous == 0 && s.DriveLeft > 0;
            if (s.Activity != Activity.Rest) _resting = false;
            else if (s.Continuous > 0 || s.DriveLeft <= 0) _resting = true;
            if (tacho)
            {
                // 45 minutos del juego son unos 2 reales en carretera: avisar solo a los 15 no da tiempo a encontrar sitio
                if (s.Activity != Activity.Rest && s.DriveLeft <= 45)
                {
                    bool late = s.DriveLeft <= 0;
                    return new GuideStep
                    {
                        Key = (late ? "stop" : "soon") + s.Stop, Urgent = late, Seconds = 15,
                        Title = (late ? T.L("Para ya: ", "Stop now: ") : T.L("Busca dónde parar: ", "Find somewhere to stop: ")) + Dashboard.StopName(s),
                        Text = (late ? "" : T.L("Te quedan menos de 45 minutos al volante, unos 2 reales en carretera.\n", "You have less than 45 minutes of driving left, about 2 real minutes on the road.\n"))
                            + (s.Stop == StopKind.Break ? T.L("Aparca y pon el freno de mano: la pausa cuenta desde ahí.", "Park and set the parking brake: the break counts from then on.")
                            : T.L("Aparca en un área de descanso y duerme.", "Park at a rest area and sleep.")),
                    };
                }
                if (rested) return new GuideStep
                {
                    Key = "rested", Title = T.L("Ya puedes seguir", "You can carry on"),
                    Text = T.L("Puedes conducir ", "You can drive ") + Dashboard.Duration(s.DriveLeft) + T.L(" hasta la próxima parada.", " until the next stop."),
                };
            }

            var j = f.Job;
            if (j != null)
            {
                string at = j.ToCompany == "" ? j.To : j.ToCompany;
                string id = j.Cargo + "|" + j.From + "|" + j.To + "|" + j.Due;
                if (f.NavKm > 0.05 && f.NavKm <= 1 && j.PlannedKm > 2) return new GuideStep
                {
                    Key = "arrive|" + id, Seconds = 20, Title = T.L("Estás llegando a ", "You are arriving at ") + at,
                    Text = T.L("Entra en la empresa, para en el icono de entrega y pulsa la tecla «Activar» (Intro, si no la has cambiado). Después, aparca el remolque donde te indique el juego.",
                        "Drive into the company, stop at the delivery icon and press the “Activate” key (Enter, unless you changed it). Then park the trailer where the game tells you."),
                };
                long left = j.Due - f.GameTime;
                return new GuideStep
                {
                    Key = "job|" + id, Title = T.L("Trabajo en marcha: ", "Job under way: ") + j.To,
                    Text = T.L($"Lleva {j.Cargo} a {at}", $"Take {j.Cargo} to {at}") + (j.Due > 0 && left > 0 && left < 60 * 24 * 60 ? T.L(" antes del ", " before ") + Dashboard.Clock(j.Due) : "") + "."
                        + T.L("\nSigue el GPS y conduce sin golpes: los daños se descuentan.", "\nFollow the GPS and avoid collisions: damage is deducted."),
                };
            }
            if (i.Job != "") return new GuideStep
            {
                Key = "take|" + i.Job, Seconds = 20, Title = T.L("Empieza tu trabajo", "Start your job"),
                Text = T.L($"Ve a «{GuideInfo.Market(i.OwnTruck)}» y acepta el que sale:\n{i.Job}.", $"Go to “{GuideInfo.Market(i.OwnTruck)}” and accept the one listed:\n{i.Job}."),
            };
            if (i.First) return new GuideStep
            {
                Key = "first", Seconds = 20, Title = T.L("Tu trabajo de introducción", "Your introductory job"),
                Text = T.L("Sigue las indicaciones de ETS2 y haz la entrega que te propone.", "Follow the ETS2 prompts and make the delivery it offers."),
            };
            return i.EmptyTo == "" ? null : new GuideStep
            {
                Key = "empty|" + i.EmptyTo, Seconds = 20, Title = T.L("Viaje sin carga: ", "Trip without cargo: ") + i.EmptyTo,
                Text = T.L($"Conduce tu camión hasta {i.EmptyTo}. No hace falta coger ningún trabajo.", $"Drive your truck to {i.EmptyTo}. You do not need to take any job."),
            };
        }
    }
}
