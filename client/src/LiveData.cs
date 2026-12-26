using System;
using System.Collections.Generic;
using System.IO;
using System.IO.MemoryMappedFiles;
using System.Text;

namespace Ets2Economy
{
    /// <summary>Trabajo en curso, con los nombres en el idioma del juego.</summary>
    public sealed class LiveJob
    {
        /// <summary>Los del juego, sin traducir.</summary>
        public string CargoId = "", FromId = "", ToId = "";
        public string Cargo = "", From = "", FromCompany = "", To = "", ToCompany = "";
        public double MassKg, PlannedKm, Income;
        /// <summary>Minuto del juego en que vence la entrega.</summary>
        public long Due;
    }

    /// <summary>Última entrega de la sesión.</summary>
    public sealed class LiveDelivery
    {
        public string To = "";
        public double Km, Damage;
    }

    /// <summary>Estado del juego en un instante, tal como lo deja el plugin en la memoria compartida.</summary>
    public sealed class LiveFrame
    {
        public string Session = "", Profile = "", Truck = "", TruckId = "";
        public int GameTime, Gear, RestStopMin;
        public bool Paused, Parking, Engine, FuelWarning;
        public double Scale, Speed, Limit, Cruise, Rpm, RpmLimit, Odometer, Fuel, FuelCapacity, FuelRange, NavKm, NavMin, TruckDamage, CargoDamage;
        public LiveJob? Job;
        /// <summary>Entregas desde que se abrió el juego.</summary>
        public int Deliveries;
        /// <summary>Trabajos terminados, entregados o cancelados, desde que se abrió el juego.</summary>
        public int Ended;
        public LiveDelivery? Delivery;

        public static LiveFrame Parse(byte[] json)
        {
            var d = WebApi.Json(json);
            var f = new LiveFrame
            {
                Session = Text(d, "session"), Profile = Text(d, "profile"), Truck = Text(d, "truck").Trim(), TruckId = Text(d, "truck_id"),
                GameTime = (int)Number(d, "game_time"), Gear = (int)Number(d, "gear"), RestStopMin = (int)Number(d, "rest_stop_min"),
                Paused = Flag(d, "paused"), Parking = Flag(d, "parking"), Engine = Flag(d, "engine"), FuelWarning = Flag(d, "fuel_warning"),
                Scale = Number(d, "scale"), Speed = Number(d, "speed_kmh"), Limit = Number(d, "limit_kmh"), Cruise = Number(d, "cruise_kmh"),
                Rpm = Number(d, "rpm"), RpmLimit = Number(d, "rpm_limit"), Odometer = Number(d, "odometer_km"),
                Fuel = Number(d, "fuel_l"), FuelCapacity = Number(d, "fuel_capacity_l"), FuelRange = Number(d, "fuel_range_km"),
                NavKm = Number(d, "nav_km"), NavMin = Number(d, "nav_min"), TruckDamage = Number(d, "truck_damage"), CargoDamage = Number(d, "cargo_damage"), Deliveries = (int)Number(d, "deliveries"), Ended = (int)Number(d, "ended"),
            };
            if (d.TryGetValue("job", out var o) && o is Dictionary<string, object> j)
            {
                f.Job = new LiveJob
                {
                    CargoId = Text(j, "cargo.id"), FromId = Text(j, "source.city.id"), ToId = Text(j, "destination.city.id"),
                    Cargo = Text(j, "cargo"), From = Text(j, "source.city"), FromCompany = Text(j, "source.company"),
                    To = Text(j, "destination.city"), ToCompany = Text(j, "destination.company"),
                    MassKg = Number(j, "cargo.mass"), PlannedKm = Number(j, "planned_distance.km"), Income = Number(j, "income"), Due = (long)Number(j, "delivery.time"),
                };
            }
            if (d.TryGetValue("delivery", out o) && o is Dictionary<string, object> e)
            {
                f.Delivery = new LiveDelivery { Km = Number(e, "distance.km"), Damage = Number(e, "cargo.damage") };
            }
            return f;
        }

        private static string Text(Dictionary<string, object> d, string k) => d.TryGetValue(k, out var v) ? Convert.ToString(v) ?? "" : "";
        private static double Number(Dictionary<string, object> d, string k) => d.TryGetValue(k, out var v) && v is IConvertible && !(v is string) ? Convert.ToDouble(v) : 0;
        private static bool Flag(Dictionary<string, object> d, string k) => d.TryGetValue(k, out var v) && v is true;
    }

    /// <summary>Lee la memoria compartida del plugin. Solo existe mientras ETS2 está abierto con «Jugar».</summary>
    public sealed class LiveReader
    {
        public const string MapName = "Local\\ETS2EconomyLive";
        private const int MaxJson = 8184;
        private int _seq;
        private DateTime _changed = DateTime.MinValue;
        private LiveFrame? _last;

        /// <returns>null si el juego no está abierto o ha dejado de escribir</returns>
        public LiveFrame? Read()
        {
            try
            {
                using var map = MemoryMappedFile.OpenExisting(MapName, MemoryMappedFileRights.Read);
                using var view = map.CreateViewAccessor(0, 0, MemoryMappedFileAccess.Read);
                for (int attempt = 0; attempt < 5; attempt++)
                {
                    int seq = view.ReadInt32(0), size = view.ReadInt32(4);
                    if (seq == _seq && _last != null) break;
                    if (seq % 2 != 0 || size <= 0 || size > MaxJson) continue;
                    var json = new byte[size];
                    view.ReadArray(8, json, 0, size);
                    if (view.ReadInt32(0) != seq) continue; // el plugin estaba escribiendo
                    _last = LiveFrame.Parse(json);
                    _seq = seq;
                    _changed = DateTime.UtcNow;
                    break;
                }
            }
            catch (Exception e) when (e is IOException || e is UnauthorizedAccessException || e is ApiException) { _last = null; }
            // Cargando una partida el juego puede tardar en dar señales; mucho más es que se ha colgado
            return DateTime.UtcNow - _changed < TimeSpan.FromSeconds(30) ? _last : null;
        }
    }
}
