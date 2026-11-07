using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

[StandardModule]
internal sealed class GameScoresHolder
{
	public static GameScores MyScores = new GameScores();

	public static void Initialize()
	{
		MyScores.Load();
	}
}
