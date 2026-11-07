using System.Diagnostics;
using System.IO;
using BlackBox.Core.Audio;
using BlackBox.Core.Library;
using NAudio.CoreAudioApi;
using NAudio.Wave;
using NAudio.Wave.SampleProviders;

namespace BlackBox.Services;

public interface ISoundService : IDisposable
{
    /// <summary>Plays the sound chosen for an effect, if sound is on.</summary>
    void Play(SoundEffect effect);

    /// <summary>Plays a sound for the settings page, even when sound effects are switched off.</summary>
    void Preview(SoundSource source, double volume);

    /// <summary>Picks up a changed setting for one effect.</summary>
    void Reload(SoundEffect effect);

    /// <summary>Copies a sound file chosen by the player into the app's sound folder.</summary>
    /// <exception cref="InvalidOperationException">The file can't be used (wrong type, too big, unreadable).</exception>
    SoundSource ImportFile(SoundEffect effect, string path);

    /// <summary>Name to show for a custom sound file.</summary>
    string DisplayName(SoundSource source);

    /// <summary>Deletes copied sound files that no effect uses any more.</summary>
    void DeleteUnusedFiles();

    /// <summary>Number of background music tracks found next to the exe.</summary>
    int MusicTrackCount { get; }

    /// <summary>Whether a game is on screen. Music plays (random tracks) while this is true and music is switched on.</summary>
    void SetMusicWanted(bool wanted);

    /// <summary>Picks up a changed music on/off setting (the volume is read live).</summary>
    void UpdateMusic();

    /// <summary>Fades out the current track and starts another random one.</summary>
    void NextTrack();
}

/// <summary>Plays nothing. Used when audio is unavailable.</summary>
public sealed class SilentSoundService : ISoundService
{
    public void Play(SoundEffect effect) { }

    public void Preview(SoundSource source, double volume) { }

    public void Reload(SoundEffect effect) { }

    public SoundSource ImportFile(SoundEffect effect, string path) =>
        throw new InvalidOperationException("Sound is not available on this computer.");

    public string DisplayName(SoundSource source) => source.FileName ?? "";

    public void DeleteUnusedFiles() { }

    public int MusicTrackCount => 0;

    public void SetMusicWanted(bool wanted) { }

    public void UpdateMusic() { }

    public void NextTrack() { }

    public void Dispose() { }
}

/// <summary>
/// Plays sound effects through one WASAPI output with a mixer, so sounds can overlap and start instantly.
/// Every sound is decoded into memory up front; the audio device is only opened when the first sound plays,
/// so starting the app makes no sound. Synthesized sounds come from <see cref="SoundSynth"/>, the arrow impact
/// ships next to the exe, and custom files are copied to %LOCALAPPDATA%\BlackBox\Sounds\Custom.
/// </summary>
public sealed class SoundService : ISoundService
{
    private const int MixRate = 48000;
    private const int MaxSeconds = 15;
    private static readonly WaveFormat MixFormat = WaveFormat.CreateIeeeFloatWaveFormat(MixRate, 2);

    private readonly AppSettings _settings;
    private readonly string _customFolder;
    private readonly Dictionary<SoundEffect, float[]?> _sounds = new();
    private readonly Dictionary<SoundSource, float[]?> _previewCache = new();
    private readonly MixingSampleProvider _mixer = new(MixFormat) { ReadFully = true };
    private readonly object _outputLock = new();
    private WasapiPlayer? _output;
    private Task? _starting;
    private bool _outputFailed;
    private bool _disposed;
    private readonly string[] _musicTracks;
    private MusicStream? _music;
    private string? _lastTrack;
    private bool _musicWanted;

    private SoundService(AppSettings settings, string root)
    {
        _settings = settings;
        _customFolder = Path.Combine(root, "Custom");
        _musicTracks = FindMusic();
    }

    private static string MusicFolder => Path.Combine(AppContext.BaseDirectory, "Sounds", "musik");

    private static string[] FindMusic()
    {
        try
        {
            return Directory.Exists(MusicFolder)
                ? Directory.EnumerateFiles(MusicFolder).Where(SoundCatalog.IsSupportedFile).Order().ToArray()
                : [];
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            return [];
        }
    }

    public static string DefaultRoot => Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "BlackBox", "Sounds");

    private static string ArrowImpactFile => Path.Combine(AppContext.BaseDirectory, "Sounds", "arrow-impact.mp3");

    /// <summary>Creates the service, or a silent one if sound can't be set up.</summary>
    public static ISoundService Create(AppSettings settings, string? root = null)
    {
        try
        {
            root ??= DefaultRoot;
            var service = new SoundService(settings, root);
            Directory.CreateDirectory(service._customFolder);
            RemoveOldCaches(root);
            foreach (SoundEffect effect in Enum.GetValues<SoundEffect>())
            {
                service.Reload(effect);
            }
            return service;
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            return new SilentSoundService();
        }
    }

    public void Play(SoundEffect effect)
    {
        if (!_settings.SoundEnabled || !_sounds.TryGetValue(effect, out var samples) || samples is null)
        {
            return;
        }
        Start(samples, _settings.SoundVolume * _settings.GetSoundVolume(effect));
    }

    public void Preview(SoundSource source, double volume)
    {
        if (!_previewCache.TryGetValue(source, out var samples))
        {
            samples = Load(source);
            _previewCache[source] = samples;
        }
        if (samples is not null)
        {
            Start(samples, volume);
        }
    }

    public void Reload(SoundEffect effect) => _sounds[effect] = Load(_settings.GetSoundSource(effect));

    public SoundSource ImportFile(SoundEffect effect, string path)
    {
        var file = new FileInfo(path);
        if (!file.Exists)
        {
            throw new InvalidOperationException("The file could not be found.");
        }
        if (!SoundCatalog.IsSupportedFile(path))
        {
            throw new InvalidOperationException($"Choose a sound file ({string.Join(", ", SoundCatalog.SupportedExtensions)}).");
        }
        if (file.Length > SoundCatalog.MaxCustomFileBytes)
        {
            throw new InvalidOperationException("The file is too big. Use a short sound under 10 MB.");
        }
        if (TryDecode(path) is null)
        {
            throw new InvalidOperationException("This file could not be read as a sound.");
        }

        string original = Path.GetFileNameWithoutExtension(path);
        string safe = new string(original.Select(c => char.IsLetterOrDigit(c) || c is '-' or '_' or ' ' ? c : '_').ToArray()).Trim();
        if (safe.Length > 40) safe = safe[..40];
        string name = $"{effect.ToString().ToLowerInvariant()}-{Guid.NewGuid().ToString("N")[..8]}-{safe}{file.Extension.ToLowerInvariant()}";
        try
        {
            File.Copy(path, Path.Combine(_customFolder, name));
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            throw new InvalidOperationException($"The file could not be copied: {ex.Message}");
        }
        return SoundSource.OfFile(name);
    }

    public string DisplayName(SoundSource source)
    {
        if (source.FileName is not { } name) return "";
        // Stored as "<effect>-<id>-<original name>.<ext>"; show the original name.
        string[] parts = Path.GetFileNameWithoutExtension(name).Split('-', 3);
        return (parts.Length == 3 && parts[2].Length > 0 ? parts[2] : Path.GetFileNameWithoutExtension(name)) + Path.GetExtension(name);
    }

    public void DeleteUnusedFiles()
    {
        var used = Enum.GetValues<SoundEffect>()
            .Select(e => _settings.GetSoundSource(e))
            .Where(s => s.Kind == SoundSourceKind.File)
            .Select(s => s.FileName)
            .ToHashSet(StringComparer.OrdinalIgnoreCase);
        foreach (string file in Directory.EnumerateFiles(_customFolder))
        {
            if (!used.Contains(Path.GetFileName(file)))
            {
                try
                {
                    File.Delete(file);
                }
                catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
                {
                    // Try again next time.
                }
            }
        }
        _previewCache.Clear();
    }

    // ----- music -----

    public int MusicTrackCount => _musicTracks.Length;

    public void SetMusicWanted(bool wanted)
    {
        _musicWanted = wanted;
        UpdateMusic();
    }

    public void UpdateMusic()
    {
        bool play = _musicWanted && _settings.MusicEnabled && _musicTracks.Length > 0;
        if (play && (_music is null || _music.IsStopping))
        {
            StartMusic();
        }
        else if (!play && _music is not null)
        {
            _music.Stop();
            _music = null;
        }
    }

    public void NextTrack()
    {
        if (_music is null) return;
        _music.Stop();
        _music = null;
        UpdateMusic();
    }

    private void StartMusic()
    {
        if (!EnsureOutput()) return;
        _music = new MusicStream(PickTrack, () => (float)Math.Clamp(_settings.MusicVolume, 0, 1));
        _mixer.AddMixerInput(_music);
    }

    /// <summary>A random track, not the one that just played. Called from the music decoding thread.</summary>
    private string PickTrack()
    {
        lock (_musicTracks)
        {
            var choices = _musicTracks.Length > 1 ? _musicTracks.Where(t => t != _lastTrack).ToArray() : _musicTracks;
            _lastTrack = choices[Random.Shared.Next(choices.Length)];
            return _lastTrack;
        }
    }

    public void Dispose()
    {
        _music?.Stop();
        lock (_outputLock)
        {
            _disposed = true;
            _output?.Dispose();
            _output = null;
        }
    }

    // ----- playback -----

    private void Start(float[] samples, double volume)
    {
        float gain = (float)Math.Clamp(volume, 0, 1);
        if (gain <= 0 || !EnsureOutput())
        {
            return;
        }
        _mixer.AddMixerInput(new BufferPlayer(samples, gain));
    }

    /// <summary>
    /// Starts opening the audio device on first use (it opens asynchronously; sounds queued in the mixer meanwhile
    /// start as soon as it is ready). Returns false if there is no usable output.
    /// </summary>
    private bool EnsureOutput()
    {
        lock (_outputLock)
        {
            if (_output is not null || _starting is not null) return true;
            if (_outputFailed || _disposed) return false;
            _starting = StartOutputAsync();
            return true;
        }
    }

    private async Task StartOutputAsync()
    {
        WasapiPlayer? player = null;
        try
        {
            // Follows the Windows default output, e.g. when headphones are plugged in. Needs async activation.
            player = await NewBuilder().WithDefaultDeviceStreamRouting().BuildAsync().ConfigureAwait(false);
        }
        catch (Exception ex)
        {
            Debug.WriteLine($"BlackBox sound: routed output unavailable, using the current device. {ex.Message}");
        }

        try
        {
            player ??= NewBuilder().Build();
            player.Init(_mixer.ToWaveProvider());
            player.Play();
            lock (_outputLock)
            {
                if (_disposed)
                {
                    player.Dispose();
                    return;
                }
                _output = player;
            }
        }
        catch (Exception ex)
        {
            Debug.WriteLine($"BlackBox sound: no audio output, sound is off. {ex}");
            player?.Dispose();
            _mixer.RemoveAllMixerInputs();
            lock (_outputLock)
            {
                _outputFailed = true;
            }
        }
        finally
        {
            lock (_outputLock)
            {
                _starting = null;
            }
        }
    }

    private static WasapiPlayerBuilder NewBuilder() =>
        new WasapiPlayerBuilder().WithSharedMode().WithLatency(40).WithCategory(AudioStreamCategory.GameEffects);

    // ----- loading -----

    /// <summary>Decoded stereo samples at the mix rate, or null for silence.</summary>
    private float[]? Load(SoundSource source)
    {
        switch (source.Kind)
        {
            case SoundSourceKind.None:
                return null;
            case SoundSourceKind.File:
                string custom = Path.Combine(_customFolder, source.FileName ?? "");
                return (File.Exists(custom) ? TryDecode(custom) : null) ?? Synthesized(BuiltInSound.Explosion);
            default:
                if (source.BuiltIn == BuiltInSound.ArrowImpact)
                {
                    return TryDecode(ArrowImpactFile) ?? Synthesized(BuiltInSound.Explosion);
                }
                return Synthesized(source.BuiltIn);
        }
    }

    private static float[] Synthesized(BuiltInSound sound)
    {
        float[] mono = SoundSynth.Render(sound);
        return Convert(new MonoBuffer(mono, SoundSynth.SampleRate));
    }

    /// <summary>Decodes an audio file (MP3, WAV, WMA, M4A, AAC) with Media Foundation, or returns null.</summary>
    private static float[]? TryDecode(string path)
    {
        if (!File.Exists(path)) return null;
        try
        {
            using var reader = new MediaFoundationReader(path);
            return Convert(reader.ToSampleProvider());
        }
        catch (Exception ex) when (ex is System.Runtime.InteropServices.COMException or InvalidOperationException
                                       or ArgumentException or IOException or InvalidDataException)
        {
            return null;
        }
    }

    /// <summary>Converts any source to stereo float samples at the mix rate (at most <see cref="MaxSeconds"/> long).</summary>
    private static float[] Convert(ISampleProvider source)
    {
        source = ToMixFormat(source);
        var all = new List<float>();
        var buffer = new float[MixRate * 2 / 10];
        int limit = MixRate * 2 * MaxSeconds;
        int read;
        while (all.Count < limit && (read = source.Read(buffer.AsSpan())) > 0)
        {
            all.AddRange(buffer.AsSpan(0, read));
        }
        return all.Count > limit ? all.GetRange(0, limit).ToArray() : all.ToArray();
    }

    /// <summary>Wraps a source so it delivers stereo samples at the mix rate.</summary>
    private static ISampleProvider ToMixFormat(ISampleProvider source)
    {
        if (source.WaveFormat.Channels == 1)
        {
            source = new MonoToStereoSampleProvider(source);
        }
        else if (source.WaveFormat.Channels > 2)
        {
            source = source.ToMono().ToStereo();
        }
        if (source.WaveFormat.SampleRate != MixRate)
        {
            source = new WdlResamplingSampleProvider(source, MixRate);
        }
        return source;
    }

    /// <summary>Sound caches from earlier versions (folders v1, v2, ...) are no longer needed.</summary>
    private static void RemoveOldCaches(string root)
    {
        if (!Directory.Exists(root)) return;
        foreach (string dir in Directory.EnumerateDirectories(root, "v*"))
        {
            try
            {
                Directory.Delete(dir, recursive: true);
            }
            catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
            {
                // Try again next start.
            }
        }
    }

    /// <summary>Plays a decoded buffer once at a fixed volume; the mixer drops it when it ends.</summary>
    private sealed class BufferPlayer(float[] samples, float gain) : ISampleProvider
    {
        private int _position;

        public WaveFormat WaveFormat => MixFormat;

        public int Read(Span<float> buffer)
        {
            int count = Math.Min(buffer.Length, samples.Length - _position);
            for (int i = 0; i < count; i++)
            {
                buffer[i] = samples[_position + i] * gain;
            }
            _position += count;
            return count;
        }
    }

    /// <summary>
    /// Endless background music: a background thread decodes random tracks (one after another) into a small buffer,
    /// so the audio thread never waits on MP3 decoding. Fades in when started and out when stopped; once faded out
    /// it ends and the mixer drops it.
    /// </summary>
    private sealed class MusicStream : ISampleProvider
    {
        private const float FadeSeconds = 1.5f;
        private static readonly TimeSpan Ahead = TimeSpan.FromSeconds(2);

        private readonly Func<string> _pickTrack;
        private readonly Func<float> _volume;
        private readonly BufferedWaveProvider _buffer = new(MixFormat, TimeSpan.FromSeconds(4))
        {
            ReadFully = true, // silence while the next track is being opened
        };
        private readonly ISampleProvider _samples;
        private readonly float _fadeStep = 1f / (FadeSeconds * MixRate * 2);
        private volatile bool _stopping;
        private volatile bool _decoderDone;
        private float _fade;

        public MusicStream(Func<string> pickTrack, Func<float> volume)
        {
            _pickTrack = pickTrack;
            _volume = volume;
            _samples = _buffer.ToSampleProvider();
            new Thread(Decode) { IsBackground = true, Name = "BlackBox music", Priority = ThreadPriority.AboveNormal }.Start();
        }

        public WaveFormat WaveFormat => MixFormat;

        public bool IsStopping => _stopping;

        public void Stop() => _stopping = true;

        public int Read(Span<float> buffer)
        {
            if ((_stopping && _fade <= 0) || (_decoderDone && _buffer.BufferedBytes == 0))
            {
                return 0; // finished: the mixer removes this input
            }
            _samples.Read(buffer);
            float volume = _volume();
            float target = _stopping ? 0 : 1;
            for (int i = 0; i < buffer.Length; i++)
            {
                if (_fade != target)
                {
                    _fade = target > _fade ? Math.Min(target, _fade + _fadeStep) : Math.Max(target, _fade - _fadeStep);
                }
                buffer[i] *= _fade * _fade * volume;
            }
            return buffer.Length;
        }

        private void Decode()
        {
            int failuresInARow = 0;
            var floats = new float[MixRate * 2 / 10];
            var bytes = new byte[floats.Length * sizeof(float)];
            try
            {
                while (!_stopping)
                {
                    string track = _pickTrack();
                    try
                    {
                        using var reader = new MediaFoundationReader(track);
                        var source = ToMixFormat(reader.ToSampleProvider());
                        int read;
                        while (!_stopping && (read = source.Read(floats.AsSpan())) > 0)
                        {
                            while (!_stopping && _buffer.BufferedDuration > Ahead)
                            {
                                Thread.Sleep(40);
                            }
                            Buffer.BlockCopy(floats, 0, bytes, 0, read * sizeof(float));
                            _buffer.AddSamples(bytes, 0, read * sizeof(float));
                        }
                        failuresInARow = 0;
                    }
                    catch (Exception ex) when (ex is System.Runtime.InteropServices.COMException or InvalidOperationException
                                                   or ArgumentException or IOException or InvalidDataException)
                    {
                        Debug.WriteLine($"BlackBox music: could not play {track}. {ex.Message}");
                        if (++failuresInARow >= 5) return;
                        continue;
                    }

                    // Let the track finish, then a short pause before the next one.
                    while (!_stopping && _buffer.BufferedBytes > 0) Thread.Sleep(50);
                    for (int i = 0; i < 20 && !_stopping; i++) Thread.Sleep(50);
                }
            }
            finally
            {
                _decoderDone = true;
            }
        }
    }

    /// <summary>Exposes synthesized mono samples as a sample provider.</summary>
    private sealed class MonoBuffer(float[] samples, int sampleRate) : ISampleProvider
    {
        private int _position;

        public WaveFormat WaveFormat { get; } = WaveFormat.CreateIeeeFloatWaveFormat(sampleRate, 1);

        public int Read(Span<float> buffer)
        {
            int count = Math.Min(buffer.Length, samples.Length - _position);
            samples.AsSpan(_position, count).CopyTo(buffer);
            _position += count;
            return count;
        }
    }
}
