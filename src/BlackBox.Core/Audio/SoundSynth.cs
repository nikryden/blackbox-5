namespace BlackBox.Core.Audio;

/// <summary>
/// Generates the game's sound effects from code (no audio files needed).
/// Output is 16-bit mono PCM WAV at 44.1 kHz. Generation is deterministic.
/// </summary>
public static class SoundSynth
{
    public const int SampleRate = 44100;

    /// <summary>Bump when a sound changes so cached files are regenerated.</summary>
    public const int Version = 2;

    /// <summary>True for the built-in sounds made by this class (the arrow impact is a recorded file).</summary>
    public static bool CanRender(BuiltInSound sound) => sound != BuiltInSound.ArrowImpact;

    public static byte[] CreateWav(BuiltInSound sound) => ToWav(Render(sound));

    /// <summary>Samples in the range -1..1.</summary>
    public static float[] Render(BuiltInSound sound)
    {
        float[] samples = sound switch
        {
            BuiltInSound.Explosion => Explosion(),
            BuiltInSound.PingPong => PingPong(),
            BuiltInSound.Laser => Laser(),
            BuiltInSound.BlipUp => Blip(660, 990, 0.07),
            BuiltInSound.BlipDown => Blip(520, 330, 0.07),
            BuiltInSound.Tick => Click(),
            BuiltInSound.Chime => Fanfare(),
            BuiltInSound.WahWah => WahWah(),
            BuiltInSound.Buzzer => Buzzer(),
            BuiltInSound.Sparkle => Sparkle(),
            _ => throw new ArgumentOutOfRangeException(nameof(sound), sound, "This sound is not synthesized."),
        };
        FadeEdges(samples);
        // Sustained, buzzy sounds are perceived much louder than short ones, so they get a lower peak.
        Normalize(samples, sound switch
        {
            BuiltInSound.Tick or BuiltInSound.BlipUp or BuiltInSound.BlipDown => 0.45f,
            BuiltInSound.WahWah or BuiltInSound.Buzzer => 0.5f,
            BuiltInSound.Laser => 0.7f,
            _ => 0.9f,
        });
        return samples;
    }

    // ----- effects -----

    /// <summary>Crack of high noise, a rumbling low-passed noise tail, and a falling sub thump.</summary>
    private static float[] Explosion()
    {
        var buffer = New(1.1);
        var random = new Random(1234);
        double low = 0, lower = 0, thumpPhase = 0;
        for (int i = 0; i < buffer.Length; i++)
        {
            double t = Time(i);
            double noise = random.NextDouble() * 2 - 1;

            // Low-pass with a cutoff that closes as the blast fades (two one-pole stages for a rounder rumble).
            double cutoff = 3500 * Math.Exp(-t * 5) + 120;
            double a = 1 - Math.Exp(-2 * Math.PI * cutoff / SampleRate);
            low += a * (noise - low);
            lower += a * (low - lower);
            double rumble = lower * 3.2 * Envelope(t, 0.004, 0.32);

            double crack = noise * Envelope(t, 0.001, 0.025) * 0.8;

            double thumpFreq = 30 + 70 * Math.Exp(-t * 9);
            thumpPhase += 2 * Math.PI * thumpFreq / SampleRate;
            double thump = Math.Sin(thumpPhase) * Envelope(t, 0.003, 0.18) * 0.9;

            buffer[i] = (float)Math.Tanh(rumble + crack + thump); // soft clip for punch
        }
        return buffer;
    }

    /// <summary>A light ball bouncing: three short "tok"s getting closer together and quieter.</summary>
    private static float[] PingPong()
    {
        var buffer = New(0.6);
        (double At, double Volume, double Pitch)[] bounces = [(0, 1.0, 1.0), (0.21, 0.6, 1.04), (0.35, 0.33, 1.08)];
        var random = new Random(77);
        foreach (var (at, volume, pitch) in bounces)
        {
            int start = (int)(at * SampleRate);
            for (int i = start; i < buffer.Length; i++)
            {
                double t = Time(i - start);
                if (t > 0.12) break;
                double body = Math.Sin(2 * Math.PI * 1250 * pitch * t) * Math.Exp(-t / 0.018)
                            + 0.45 * Math.Sin(2 * Math.PI * 2650 * pitch * t) * Math.Exp(-t / 0.009)
                            + 0.25 * Math.Sin(2 * Math.PI * 520 * pitch * t) * Math.Exp(-t / 0.03);
                double click = (random.NextDouble() * 2 - 1) * Math.Exp(-t / 0.0015) * 0.6;
                buffer[i] += (float)((body + click) * volume);
            }
        }
        return buffer;
    }

    /// <summary>"Pew": a fast falling sweep with a bit of wobble and a short echo.</summary>
    private static float[] Laser()
    {
        var buffer = New(0.5);
        double phase = 0;
        for (int i = 0; i < buffer.Length; i++)
        {
            double t = Time(i);
            double freq = 1600 * Math.Exp(-t * 7) + 180 + 25 * Math.Sin(2 * Math.PI * 28 * t);
            phase += 2 * Math.PI * freq / SampleRate;
            double tone = Math.Sin(phase) + 0.3 * Math.Sin(3 * phase) + 0.15 * Math.Sin(5 * phase);
            buffer[i] = (float)(tone * Envelope(t, 0.004, 0.11));
        }
        int delay = (int)(0.09 * SampleRate);
        for (int i = buffer.Length - 1; i >= delay; i--)
        {
            buffer[i] += buffer[i - delay] * 0.35f;
        }
        return buffer;
    }

    private static float[] Blip(double fromHz, double toHz, double seconds)
    {
        var buffer = New(seconds + 0.03);
        double phase = 0;
        for (int i = 0; i < buffer.Length; i++)
        {
            double t = Time(i);
            double freq = fromHz + (toHz - fromHz) * Math.Min(1, t / seconds);
            phase += 2 * Math.PI * freq / SampleRate;
            buffer[i] = (float)(Triangle(phase) * Envelope(t, 0.003, seconds / 3));
        }
        return buffer;
    }

    private static float[] Click()
    {
        var buffer = New(0.04);
        for (int i = 0; i < buffer.Length; i++)
        {
            double t = Time(i);
            buffer[i] = (float)(Math.Sin(2 * Math.PI * 2200 * t) * Math.Exp(-t / 0.006));
        }
        return buffer;
    }

    /// <summary>Rising bell arpeggio C-E-G-C.</summary>
    private static float[] Fanfare()
    {
        var buffer = New(1.3);
        double[] notes = [523.25, 659.25, 783.99, 1046.5];
        for (int n = 0; n < notes.Length; n++)
        {
            double start = n * 0.11;
            double decay = n == notes.Length - 1 ? 0.45 : 0.2;
            AddBell(buffer, start, notes[n], decay, n == notes.Length - 1 ? 1.0 : 0.8);
        }
        return buffer;
    }

    /// <summary>A quick, high bell arpeggio G-C-E-G for a reward (higher and shorter than the victory chime).</summary>
    private static float[] Sparkle()
    {
        var buffer = New(1.0);
        double[] notes = [1567.98, 2093.0, 2637.02, 3135.96];
        for (int n = 0; n < notes.Length; n++)
        {
            bool last = n == notes.Length - 1;
            AddBell(buffer, n * 0.07, notes[n], last ? 0.35 : 0.15, last ? 1.0 : 0.7);
        }
        return buffer;
    }

    /// <summary>Sad trombone-ish "wah wah wah-waaah".</summary>
    private static float[] WahWah()
    {
        var buffer = New(1.5);
        (double At, double Length, double Hz)[] notes = [(0, 0.28, 392), (0.3, 0.28, 370), (0.6, 0.28, 349), (0.9, 0.6, 330)];
        foreach (var (at, length, hz) in notes)
        {
            int start = (int)(at * SampleRate);
            double phase = 0;
            for (int i = start; i < buffer.Length; i++)
            {
                double t = Time(i - start);
                if (t > length + 0.05) break;
                double vibrato = t > 0.12 && length > 0.4 ? 6 * Math.Sin(2 * Math.PI * 6 * t) : 0;
                phase += 2 * Math.PI * (hz + vibrato) / SampleRate;
                double tone = Saw(phase) * 0.6 + Math.Sin(phase) * 0.4;
                double env = Math.Min(1, t / 0.02) * (t < length ? 1 : Math.Max(0, 1 - (t - length) / 0.05));
                double wah = 0.55 + 0.45 * Math.Sin(Math.PI * Math.Min(1, t / length)); // swell
                buffer[i] += (float)(tone * env * wah * 0.7);
            }
        }
        return buffer;
    }

    /// <summary>Two harsh buzzer blasts.</summary>
    private static float[] Buzzer()
    {
        var buffer = New(0.75);
        for (int i = 0; i < buffer.Length; i++)
        {
            double t = Time(i);
            bool on = t < 0.3 || (t > 0.38 && t < 0.7);
            if (!on) continue;
            double local = t < 0.3 ? t : t - 0.38;
            double phase = 2 * Math.PI * 140 * t;
            double tone = Saw(phase) * 0.6 + Saw(phase * 1.01) * 0.4;
            double env = Math.Min(1, local / 0.01) * Math.Min(1, (0.3 - Math.Min(local, 0.3)) / 0.02 + 0.001);
            buffer[i] = (float)(tone * env);
        }
        return buffer;
    }

    // ----- helpers -----

    private static void AddBell(float[] buffer, double start, double hz, double decay, double volume)
    {
        int first = (int)(start * SampleRate);
        for (int i = first; i < buffer.Length; i++)
        {
            double t = Time(i - first);
            double env = Math.Min(1, t / 0.004) * Math.Exp(-t / decay);
            if (env < 0.0005 && t > 0.05) break;
            double tone = Math.Sin(2 * Math.PI * hz * t) + 0.35 * Math.Sin(2 * Math.PI * hz * 2 * t) * Math.Exp(-t / 0.08)
                        + 0.15 * Math.Sin(2 * Math.PI * hz * 3.01 * t) * Math.Exp(-t / 0.05);
            buffer[i] += (float)(tone * env * volume);
        }
    }

    private static float[] New(double seconds) => new float[(int)(seconds * SampleRate)];

    private static double Time(int sample) => (double)sample / SampleRate;

    /// <summary>Linear attack, then exponential decay with time constant <paramref name="decay"/>.</summary>
    private static double Envelope(double t, double attack, double decay) =>
        t < attack ? t / attack : Math.Exp(-(t - attack) / decay);

    private static double Triangle(double phase)
    {
        double x = phase / (2 * Math.PI) % 1.0;
        return 4 * Math.Abs(x - 0.5) - 1;
    }

    private static double Saw(double phase) => 2 * (phase / (2 * Math.PI) % 1.0) - 1;

    /// <summary>Short fades at both ends so sounds never start or stop with a click.</summary>
    private static void FadeEdges(float[] samples)
    {
        int fadeIn = Math.Min(samples.Length / 4, SampleRate / 2000);
        int fadeOut = Math.Min(samples.Length / 4, SampleRate / 100);
        for (int i = 0; i < fadeIn; i++) samples[i] *= (float)i / fadeIn;
        for (int i = 0; i < fadeOut; i++) samples[samples.Length - 1 - i] *= (float)i / fadeOut;
    }

    private static void Normalize(float[] samples, float peak)
    {
        float max = 0;
        foreach (float s in samples) max = Math.Max(max, Math.Abs(s));
        if (max <= 0) return;
        float gain = peak / max;
        for (int i = 0; i < samples.Length; i++) samples[i] *= gain;
    }

    private static byte[] ToWav(float[] samples)
    {
        const short channels = 1, bits = 16;
        int dataBytes = samples.Length * 2;
        using var stream = new MemoryStream(44 + dataBytes);
        using var w = new BinaryWriter(stream);
        w.Write("RIFF"u8);
        w.Write(36 + dataBytes);
        w.Write("WAVE"u8);
        w.Write("fmt "u8);
        w.Write(16);
        w.Write((short)1); // PCM
        w.Write(channels);
        w.Write(SampleRate);
        w.Write(SampleRate * channels * bits / 8);
        w.Write((short)(channels * bits / 8));
        w.Write(bits);
        w.Write("data"u8);
        w.Write(dataBytes);
        foreach (float s in samples)
        {
            w.Write((short)Math.Round(Math.Clamp(s, -1f, 1f) * short.MaxValue));
        }
        w.Flush();
        return stream.ToArray();
    }
}
