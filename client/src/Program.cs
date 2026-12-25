using System;
using System.Threading;
using System.Windows.Forms;

namespace Ets2Economy
{
    public static class Program
    {
        [STAThread]
        public static void Main(string[] args)
        {
            // Dos copias a la vez leerían los mismos ficheros de telemetría
            using var mutex = new Mutex(true, "ETS2EconomyClient", out bool first);
            bool updated = Updater.FinishReplace(args, mutex);
            if (!first && !updated) return;
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new MainForm(updated));
        }
    }
}
