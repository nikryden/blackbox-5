using System.Diagnostics;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

public class BallInfo
{
	private int _X;

	private int _y;

	private string _name;

	public int X
	{
		get
		{
			return _X;
		}
		set
		{
			_X = value;
		}
	}

	public int Y
	{
		get
		{
			return _y;
		}
		set
		{
			_y = value;
		}
	}

	public int Name
	{
		get
		{
			return Conversions.ToInteger(_name);
		}
		set
		{
			_name = Conversions.ToString(value);
		}
	}

	[DebuggerNonUserCode]
	public BallInfo()
	{
	}

	public override string ToString()
	{
		return Conversions.ToString(X) + Conversions.ToString(Y);
	}
}
