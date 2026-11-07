using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Linq;
using System.Runtime.CompilerServices;
using System.Xml.Serialization;
using Microsoft.VisualBasic.CompilerServices;
using Timeonline.Windows.Data;

namespace BlackBox.Timeonline;

public class GameList
{
	private string _Path;

	private string _lastError;

	public List<Gameinfo> GameLists
	{
		[DebuggerNonUserCode]
		get;
		[DebuggerNonUserCode]
		set;
	}

	[XmlIgnore]
	public List<Gameinfo> SortedList => GameLists.OrderBy([SpecialName] (Gameinfo i) => i.Count).ToList();

	[XmlIgnore]
	public ObservableDictionary<int, List<Gameinfo>> SortedDicktionary
	{
		get
		{
			ObservableDictionary<int, List<Gameinfo>> observableDictionary = new ObservableDictionary<int, List<Gameinfo>>();
			foreach (Gameinfo item in (from i in GameLists
				orderby i.Count, i.Name
				select i).ToList())
			{
				if (observableDictionary.ContainsKey(item.Count))
				{
					observableDictionary[item.Count].Add(item);
					continue;
				}
				List<Gameinfo> list = new List<Gameinfo>();
				list.Add(item);
				observableDictionary.Add(item.Count, list);
			}
			return observableDictionary;
		}
	}

	public object LastError => _lastError;

	public GameList()
	{
		_Path = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "TimeOnline\\BlackBox\\ListOfGames.xml");
		_lastError = "";
		List<Gameinfo> gameLists = new List<Gameinfo>();
		GameLists = gameLists;
	}

	public bool Add(Gameinfo GameInf)
	{
		if ((!GameIdExists(GameInf.Id) && !GameNameExists(GameInf.Name)) ? true : false)
		{
			GameLists.Add(GameInf);
			return true;
		}
		if ((!GameIdExists(GameInf.Id) && GameNameExists(GameInf.Name)) ? true : false)
		{
			string name = GameInf.Name;
			int num = 1;
			while (GameNameExists(name))
			{
				name = GameInf.Name + Conversions.ToString(num);
				num = checked(num + 1);
			}
			GameInf.Name = name;
			GameLists.Add(GameInf);
			return true;
		}
		_lastError = "Can't add game. Game allready exists";
		return false;
	}

	public void UpdateGame(Gameinfo GameInf)
	{
	}

	public Gameinfo GetGameById(string Id)
	{
		return GameLists.Where([SpecialName] (Gameinfo i) => Operators.CompareString(i.Id, Id, TextCompare: false) == 0).DefaultIfEmpty(new Gameinfo
		{
			Name = "",
			Id = Conversions.ToString(0),
			Count = 0
		}).First();
	}

	public bool GameNameExists(string Name)
	{
		return GameLists.Where([SpecialName] (Gameinfo i) => Operators.CompareString(i.Name.ToLower(), Name.ToLower(), TextCompare: false) == 0).Count() > 0;
	}

	public bool GameIdExists(string Id)
	{
		return GameLists.Where([SpecialName] (Gameinfo i) => Operators.CompareString(i.Id, Id, TextCompare: false) == 0).Count() > 0;
	}

	public Gameinfo GetGameByName(string Name)
	{
		return GameLists.Where([SpecialName] (Gameinfo i) => Operators.CompareString(i.Name.ToLower(), Name.ToLower(), TextCompare: false) == 0).DefaultIfEmpty(new Gameinfo
		{
			Name = "",
			Id = Conversions.ToString(0),
			Count = 0
		}).First();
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
			XmlSerializer xmlSerializer = new XmlSerializer(typeof(List<Gameinfo>));
			GameLists = (List<Gameinfo>)xmlSerializer.Deserialize(new StreamReader(_Path));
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
		XmlSerializer xmlSerializer = new XmlSerializer(typeof(List<Gameinfo>));
		xmlSerializer.Serialize(fileStream, GameLists);
		fileStream.Close();
	}
}
