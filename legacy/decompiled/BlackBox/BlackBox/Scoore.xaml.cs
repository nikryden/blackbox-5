using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Linq;
using System.Runtime.CompilerServices;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Input;
using System.Windows.Markup;
using BlackBox.Timeonline;
using Microsoft.VisualBasic.CompilerServices;

namespace BlackBox;

[DesignerGenerated]
public partial class Scoore : Window, IComponentConnector, IStyleConnector
{
	private static List<WeakReference> __ENCList = new List<WeakReference>();

	private GameList _ListOfGame;

	public bool LoadGame;

	public Gameinfo ReturnGameInfo;

	private Gameinfo _gameInfo;

	[AccessedThroughProperty("Button1")]
	private Button _Button1;

	[AccessedThroughProperty("Image1")]
	private Image _Image1;

	[AccessedThroughProperty("TabControl1")]
	private TabControl _TabControl1;

	[AccessedThroughProperty("TabItem1")]
	private TabItem _TabItem1;

	[AccessedThroughProperty("TextBlock1")]
	private TextBlock _TextBlock1;

	[AccessedThroughProperty("lblNumOfBalls")]
	private TextBlock _lblNumOfBalls;

	[AccessedThroughProperty("TextBlock3")]
	private TextBlock _TextBlock3;

	[AccessedThroughProperty("TextBlock4")]
	private TextBlock _TextBlock4;

	[AccessedThroughProperty("lblTimeTaken")]
	private TextBlock _lblTimeTaken;

	[AccessedThroughProperty("lblScore")]
	private TextBlock _lblScore;

	[AccessedThroughProperty("TextBlock7")]
	private TextBlock _TextBlock7;

	[AccessedThroughProperty("lblGameId")]
	private TextBlock _lblGameId;

	[AccessedThroughProperty("lblName")]
	private TextBlock _lblName;

	[AccessedThroughProperty("lblName2")]
	private TextBlock _lblName2;

	[AccessedThroughProperty("stpNewName")]
	private StackPanel _stpNewName;

	[AccessedThroughProperty("txtName2")]
	private TextBox _txtName2;

	[AccessedThroughProperty("Button2")]
	private Button _Button2;

	[AccessedThroughProperty("Grid1")]
	private Grid _Grid1;

	[AccessedThroughProperty("lbGames")]
	private ListBox _lbGames;

	[AccessedThroughProperty("btnOk")]
	private Button _btnOk;

	internal virtual Button Button1
	{
		[DebuggerNonUserCode]
		get
		{
			return _Button1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = Button1_Click;
			if (_Button1 != null)
			{
				_Button1.Click -= value2;
			}
			_Button1 = value;
			if (_Button1 != null)
			{
				_Button1.Click += value2;
			}
		}
	}

	internal virtual Image Image1
	{
		[DebuggerNonUserCode]
		get
		{
			return _Image1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_Image1 = value;
		}
	}

	internal virtual TabControl TabControl1
	{
		[DebuggerNonUserCode]
		get
		{
			return _TabControl1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_TabControl1 = value;
		}
	}

	internal virtual TabItem TabItem1
	{
		[DebuggerNonUserCode]
		get
		{
			return _TabItem1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_TabItem1 = value;
		}
	}

	internal virtual TextBlock TextBlock1
	{
		[DebuggerNonUserCode]
		get
		{
			return _TextBlock1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_TextBlock1 = value;
		}
	}

	internal virtual TextBlock lblNumOfBalls
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblNumOfBalls;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblNumOfBalls = value;
		}
	}

	internal virtual TextBlock TextBlock3
	{
		[DebuggerNonUserCode]
		get
		{
			return _TextBlock3;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_TextBlock3 = value;
		}
	}

	internal virtual TextBlock TextBlock4
	{
		[DebuggerNonUserCode]
		get
		{
			return _TextBlock4;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_TextBlock4 = value;
		}
	}

	internal virtual TextBlock lblTimeTaken
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblTimeTaken;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblTimeTaken = value;
		}
	}

	internal virtual TextBlock lblScore
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblScore;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblScore = value;
		}
	}

	internal virtual TextBlock TextBlock7
	{
		[DebuggerNonUserCode]
		get
		{
			return _TextBlock7;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_TextBlock7 = value;
		}
	}

	internal virtual TextBlock lblGameId
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblGameId;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblGameId = value;
		}
	}

	internal virtual TextBlock lblName
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblName;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblName = value;
		}
	}

	internal virtual TextBlock lblName2
	{
		[DebuggerNonUserCode]
		get
		{
			return _lblName2;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lblName2 = value;
		}
	}

	internal virtual StackPanel stpNewName
	{
		[DebuggerNonUserCode]
		get
		{
			return _stpNewName;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_stpNewName = value;
		}
	}

	internal virtual TextBox txtName2
	{
		[DebuggerNonUserCode]
		get
		{
			return _txtName2;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_txtName2 = value;
		}
	}

	internal virtual Button Button2
	{
		[DebuggerNonUserCode]
		get
		{
			return _Button2;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = Button2_Click;
			if (_Button2 != null)
			{
				_Button2.Click -= value2;
			}
			_Button2 = value;
			if (_Button2 != null)
			{
				_Button2.Click += value2;
			}
		}
	}

	internal virtual Grid Grid1
	{
		[DebuggerNonUserCode]
		get
		{
			return _Grid1;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_Grid1 = value;
		}
	}

	internal virtual ListBox lbGames
	{
		[DebuggerNonUserCode]
		get
		{
			return _lbGames;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			_lbGames = value;
		}
	}

	internal virtual Button btnOk
	{
		[DebuggerNonUserCode]
		get
		{
			return _btnOk;
		}
		[MethodImpl(MethodImplOptions.Synchronized)]
		[DebuggerNonUserCode]
		set
		{
			RoutedEventHandler value2 = btnOk_Click;
			if (_btnOk != null)
			{
				_btnOk.Click -= value2;
			}
			_btnOk = value;
			if (_btnOk != null)
			{
				_btnOk.Click += value2;
			}
		}
	}

	[DebuggerNonUserCode]
	private static void __ENCAddToList(object value)
	{
		checked
		{
			lock (__ENCList)
			{
				if (__ENCList.Count == __ENCList.Capacity)
				{
					int num = 0;
					int num2 = __ENCList.Count - 1;
					int num3 = 0;
					while (true)
					{
						int num4 = num3;
						int num5 = num2;
						if (num4 > num5)
						{
							break;
						}
						WeakReference weakReference = __ENCList[num3];
						if (weakReference.IsAlive)
						{
							if (num3 != num)
							{
								__ENCList[num] = __ENCList[num3];
							}
							num++;
						}
						num3++;
					}
					__ENCList.RemoveRange(num, __ENCList.Count - num);
					__ENCList.Capacity = __ENCList.Count;
				}
				__ENCList.Add(new WeakReference(RuntimeHelpers.GetObjectValue(value)));
			}
		}
	}

	public Scoore()
	{
		MouseLeftButtonDown += Scoore_MouseLeftButtonDown;
		__ENCAddToList(this);
		_ListOfGame = new GameList();
		LoadGame = false;
		_gameInfo = new Gameinfo();
		InitializeComponent();
		Initialize();
	}

	public void Initialize()
	{
		if (GameScoresHolder.MyScores.Scores.Count > 0)
		{
			lblGameId.Text = GameScoresHolder.MyScores.Scores.Last().Gameid;
			lblNumOfBalls.Text = Conversions.ToString(GameScoresHolder.MyScores.Scores.Last().NumberOfAtoms);
			lblScore.Text = Conversions.ToString(GameScoresHolder.MyScores.Scores.Last().Points);
			TimeSpan timeSpan = new TimeSpan(GameScoresHolder.MyScores.Scores.Last().Timetaken);
			lblTimeTaken.Text = string.Format("{0}:{1}:{2} (hh:mm:ss)", timeSpan.Hours.ToString("00"), timeSpan.Minutes.ToString("00"), timeSpan.Seconds.ToString("00"));
			IEnumerable<Score> source = GameScoresHolder.MyScores.Scores.Where([SpecialName] (Score i) => (Operators.CompareString(i.Gameid, GameScoresHolder.MyScores.Scores.Last().Gameid, TextCompare: false) == 0 && Operators.CompareString(i.Name, string.Empty, TextCompare: false) != 0) ? true : false);
			if (source.Count() > 0)
			{
				stpNewName.Visibility = Visibility.Collapsed;
				lblName2.Visibility = Visibility.Visible;
				lblName2.Text = source.First().Name;
			}
			else
			{
				lblName2.Visibility = Visibility.Collapsed;
				stpNewName.Visibility = Visibility.Visible;
			}
		}
		_ListOfGame.Load();
		lbGames.ItemsSource = _ListOfGame.SortedDicktionary;
	}

	private void Button1_Click(object sender, RoutedEventArgs e)
	{
		Close();
	}

	private void Scoore_MouseLeftButtonDown(object sender, MouseButtonEventArgs e)
	{
		DragMove();
	}

	private void Button2_Click(object sender, RoutedEventArgs e)
	{
		GameScoresHolder.MyScores.Scores.Last().Name = txtName2.Text;
		stpNewName.Visibility = Visibility.Collapsed;
		lblName2.Visibility = Visibility.Visible;
		lblName2.Text = txtName2.Text;
		GameScoresHolder.MyScores.Save();
	}

	private void btnOk_Click(object sender, RoutedEventArgs e)
	{
		ReturnGameInfo = _gameInfo;
		LoadGame = true;
		Close();
	}

	private void ListBox_SelectionChanged(object sender, SelectionChangedEventArgs e)
	{
		ListBox listBox = (ListBox)sender;
		if (listBox.SelectedItem is Gameinfo)
		{
			_gameInfo = (Gameinfo)listBox.SelectedItem;
		}
	}
}
