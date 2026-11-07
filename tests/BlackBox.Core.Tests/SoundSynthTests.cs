using BlackBox.Core.Audio;

namespace BlackBox.Core.Tests;

public class SoundSynthTests
{
    public static TheoryData<BuiltInSound> Synthesized => new(Enum.GetValues<BuiltInSound>().Where(SoundSynth.CanRender));

    [Theory]
    [MemberData(nameof(Synthesized))]
    public void Every_sound_is_audible_short_and_never_clips(BuiltInSound sound)
    {
        float[] samples = SoundSynth.Render(sound);

        double seconds = (double)samples.Length / SoundSynth.SampleRate;
        Assert.InRange(seconds, 0.02, 2.0);
        Assert.All(samples, s => Assert.InRange(s, -1f, 1f));
        Assert.True(samples.Max(Math.Abs) > 0.3f, "sound is too quiet");
        Assert.True(Math.Abs(samples[0]) < 0.05f && Math.Abs(samples[^1]) < 0.05f, "sound should fade in and out without a click");
    }

    [Theory]
    [MemberData(nameof(Synthesized))]
    public void Wav_has_a_valid_pcm_header(BuiltInSound sound)
    {
        byte[] wav = SoundSynth.CreateWav(sound);

        Assert.Equal("RIFF"u8.ToArray(), wav[0..4]);
        Assert.Equal("WAVE"u8.ToArray(), wav[8..12]);
        Assert.Equal(wav.Length - 8, BitConverter.ToInt32(wav, 4));
        Assert.Equal(SoundSynth.SampleRate, BitConverter.ToInt32(wav, 24));
        Assert.Equal(wav.Length - 44, BitConverter.ToInt32(wav, 40));
    }

    [Fact]
    public void Generation_is_deterministic_and_sounds_differ()
    {
        Assert.Equal(SoundSynth.CreateWav(BuiltInSound.Explosion), SoundSynth.CreateWav(BuiltInSound.Explosion));
        var all = Enum.GetValues<BuiltInSound>().Where(SoundSynth.CanRender)
            .Select(s => Convert.ToBase64String(SoundSynth.CreateWav(s))).ToList();
        Assert.Equal(all.Count, all.Distinct().Count());
    }

    [Fact]
    public void Arrow_impact_is_a_recorded_file_not_synthesized()
    {
        Assert.False(SoundSynth.CanRender(BuiltInSound.ArrowImpact));
        Assert.Throws<ArgumentOutOfRangeException>(() => SoundSynth.Render(BuiltInSound.ArrowImpact));
    }
}

public class SoundCatalogTests
{
    [Fact]
    public void Every_effect_has_a_default_title_and_description()
    {
        foreach (var effect in Enum.GetValues<SoundEffect>())
        {
            Assert.True(Enum.IsDefined(SoundCatalog.DefaultFor(effect)));
            Assert.NotEmpty(SoundCatalog.Title(effect));
            Assert.NotEmpty(SoundCatalog.Description(effect));
        }
        Assert.Equal(BuiltInSound.ArrowImpact, SoundCatalog.DefaultFor(SoundEffect.Hit));
    }

    [Theory]
    [InlineData("builtin:PingPong")]
    [InlineData("file:hit-1a2b.mp3")]
    [InlineData("none")]
    public void Sources_round_trip(string text)
    {
        Assert.True(SoundSource.TryParse(text, out var source));
        Assert.Equal(text, source.Value.ToString());
    }

    [Theory]
    [InlineData("")]
    [InlineData("builtin:Nope")]
    [InlineData("file:")]
    [InlineData(@"file:..\..\evil.mp3")]
    [InlineData(@"file:C:\Windows\x.wav")]
    [InlineData("something")]
    public void Invalid_or_unsafe_sources_are_rejected(string text) => Assert.False(SoundSource.TryParse(text, out _));

    [Theory]
    [InlineData("a.mp3", true)]
    [InlineData("a.WAV", true)]
    [InlineData("a.m4a", true)]
    [InlineData("a.exe", false)]
    [InlineData("a", false)]
    public void Only_audio_files_are_supported(string path, bool expected) => Assert.Equal(expected, SoundCatalog.IsSupportedFile(path));
}
