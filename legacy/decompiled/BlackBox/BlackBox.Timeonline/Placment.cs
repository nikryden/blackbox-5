using System.Diagnostics;

namespace BlackBox.Timeonline;

public class Placment
{
	public int X
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public int Y
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public Placment()
	{
		int x = 0;
		X = x;
		x = 0;
		Y = x;
	}
}
