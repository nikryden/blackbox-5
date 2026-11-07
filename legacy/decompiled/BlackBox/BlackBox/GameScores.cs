using System;
using System.Collections.Generic;
using System.Collections.ObjectModel;
using System.IO;
using System.Linq;
using System.Runtime.CompilerServices;
using System.Xml.Serialization;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

public class GameScores
{
	private string _Path;

	private ObservableCollection<Score> _Scores;

	public ObservableCollection<Score> Scores
	{
		get
		{
			return _Scores;
		}
		set
		{
			_Scores = value;
		}
	}

	public Score Add
	{
		set
		{
			IEnumerable<Score> enumerable = _Scores.Where([SpecialName] (Score i) => Operators.CompareString(i.Gameid, value.Gameid, TextCompare: false) == 0);
		}
	}

	public GameScores()
	{
		_Path = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "TimeOnline\\BlackBox\\Score.xml");
		_Scores = new ObservableCollection<Score>();
	}

	public void Load()
	{
		FileInfo fileInfo = new FileInfo(_Path);
		if (!fileInfo.Directory.Exists)
		{
			fileInfo.Directory.Create();
		}
		else if (fileInfo.Exists)
		{
			XmlSerializer xmlSerializer = new XmlSerializer(typeof(ObservableCollection<Score>));
			Scores = (ObservableCollection<Score>)xmlSerializer.Deserialize(new StreamReader(_Path));
		}
	}

	public void Save()
	{
		FileInfo fileInfo = new FileInfo(_Path);
		if (!fileInfo.Directory.Exists)
		{
			fileInfo.Directory.Create();
		}
		FileStream fileStream = new FileStream(_Path, FileMode.Create);
		XmlSerializer xmlSerializer = new XmlSerializer(typeof(ObservableCollection<Score>));
		xmlSerializer.Serialize(fileStream, Scores);
		fileStream.Close();
	}
}
