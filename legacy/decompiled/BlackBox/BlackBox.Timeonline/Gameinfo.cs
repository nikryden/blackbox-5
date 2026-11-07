using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Xml.Serialization;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox.Timeonline;

public class Gameinfo
{
	private string _placments;

	public string Id
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public int Count
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public string Name
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public DateTime DateScored
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public int MaxPoint
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public TimeSpan TimeTaken
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	public string ScoreAvatarName
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	[XmlIgnore]
	public List<BallInfo> Placments
	{
		get
		{
			string id = Id;
			List<BallInfo> list = new List<BallInfo>();
			string text = CryptItNow.Decrypt(id);
			checked
			{
				int num = text.Length - 1;
				int num2 = 0;
				while (true)
				{
					int num3 = num2;
					int num4 = num;
					if (num3 > num4)
					{
						break;
					}
					list.Add(new BallInfo
					{
						X = Conversions.ToInteger(text.Substring(num2, 1)),
						Y = Conversions.ToInteger(text.Substring(num2 + 1, 1))
					});
					num2 += 2;
				}
				return list;
			}
		}
	}

	public Gameinfo()
	{
		DateScored = default;
		string scoreAvatarName = "";
		ScoreAvatarName = scoreAvatarName;
		_placments = "";
		Count = 0;
	}

	public Gameinfo(List<BallInfo> Placments)
	{
		DateScored = default;
		string scoreAvatarName = "";
		ScoreAvatarName = scoreAvatarName;
		_placments = "";
		AddPlacements(Placments);
	}

	public void AddPlacements(List<BallInfo> Placments)
	{
		_placments = "";
		Count = 0;
		foreach (BallInfo Placment in Placments)
		{
			AddPlacment(Placment);
		}
	}

	public void AddPlacment(BallInfo Ballinfo)
	{
		_placments = _placments + Conversions.ToString(Ballinfo.X) + Conversions.ToString(Ballinfo.Y);
		Id = CryptItNow.Encrypt(_placments);
		checked
		{
			Count++;
		}
	}

	public override string ToString()
	{
		return "Game name:" + Name + " Atoms:" + Conversions.ToString(Count);
	}
}
