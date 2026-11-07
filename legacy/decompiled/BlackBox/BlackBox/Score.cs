using System;

namespace BlackBox;

public class Score
{
	private string _gameId;

	private TimeSpan _timetaken;

	private int _points;

	private string _name;

	private DateTime _date;

	private int _numAtoms;

	public string Gameid
	{
		get
		{
			return _gameId;
		}
		set
		{
			_gameId = value;
		}
	}

	public long Timetaken
	{
		get
		{
			return _timetaken.Ticks;
		}
		set
		{
			ref TimeSpan timetaken = ref _timetaken;
			timetaken = new TimeSpan(value);
		}
	}

	public int Points
	{
		get
		{
			return _points;
		}
		set
		{
			_points = value;
		}
	}

	public string Name
	{
		get
		{
			return _name;
		}
		set
		{
			_name = value;
		}
	}

	public DateTime PlayDate
	{
		get
		{
			return _date;
		}
		set
		{
			_date = value;
		}
	}

	public int NumberOfAtoms
	{
		get
		{
			return _numAtoms;
		}
		set
		{
			_numAtoms = value;
		}
	}

	public Score()
	{
		_gameId = "";
		_points = 0;
		_name = "";
	}

	public override string ToString()
	{
		return string.Format("", Gameid, Name, NumberOfAtoms, PlayDate.ToString(), Points, Timetaken.ToString("HH:mm:ss"));
	}
}
