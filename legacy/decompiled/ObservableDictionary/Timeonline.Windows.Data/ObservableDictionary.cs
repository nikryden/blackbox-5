using System;
using System.Collections;
using System.Collections.Generic;
using System.Collections.ObjectModel;
using System.Collections.Specialized;
using System.ComponentModel;
using System.Runtime.Serialization;

namespace Timeonline.Windows.Data;

[Serializable]
public class ObservableDictionary<TKey, TValue> : IDictionary<TKey, TValue>, ICollection<KeyValuePair<TKey, TValue>>, IEnumerable<KeyValuePair<TKey, TValue>>, IDictionary, ICollection, IEnumerable, ISerializable, IDeserializationCallback, INotifyCollectionChanged, INotifyPropertyChanged
{
	protected class KeyedDictionaryEntryCollection<TKey> : KeyedCollection<TKey, DictionaryEntry>
	{
		public KeyedDictionaryEntryCollection()
		{
		}

		public KeyedDictionaryEntryCollection(IEqualityComparer<TKey> comparer)
			: base(comparer)
		{
		}

		protected override TKey GetKeyForItem(DictionaryEntry entry)
		{
			return (TKey)entry.Key;
		}
	}

	[Serializable]
	public struct Enumerator<TKey, TValue> : IEnumerator<KeyValuePair<TKey, TValue>>, IDisposable, IDictionaryEnumerator, IEnumerator
	{
		private ObservableDictionary<TKey, TValue> _dictionary;

		private int _version;

		private int _index;

		private KeyValuePair<TKey, TValue> _current;

		private bool _isDictionaryEntryEnumerator;

		public KeyValuePair<TKey, TValue> Current
		{
			get
			{
				ValidateCurrent();
				return _current;
			}
		}

		object IEnumerator.Current
		{
			get
			{
				ValidateCurrent();
				if (_isDictionaryEntryEnumerator)
				{
					return new DictionaryEntry(_current.Key, _current.Value);
				}
				return new KeyValuePair<TKey, TValue>(_current.Key, _current.Value);
			}
		}

		DictionaryEntry IDictionaryEnumerator.Entry
		{
			get
			{
				ValidateCurrent();
				return new DictionaryEntry(_current.Key, _current.Value);
			}
		}

		object IDictionaryEnumerator.Key
		{
			get
			{
				ValidateCurrent();
				return _current.Key;
			}
		}

		object IDictionaryEnumerator.Value
		{
			get
			{
				ValidateCurrent();
				return _current.Value;
			}
		}

		internal Enumerator(ObservableDictionary<TKey, TValue> dictionary, bool isDictionaryEntryEnumerator)
		{
			_dictionary = dictionary;
			_version = dictionary._version;
			_index = -1;
			_isDictionaryEntryEnumerator = isDictionaryEntryEnumerator;
			_current = default;
		}

		public void Dispose()
		{
		}

		public bool MoveNext()
		{
			ValidateVersion();
			_index++;
			if (_index < _dictionary._keyedEntryCollection.Count)
			{
				_current = new KeyValuePair<TKey, TValue>((TKey)_dictionary._keyedEntryCollection[_index].Key, (TValue)_dictionary._keyedEntryCollection[_index].Value);
				return true;
			}
			_index = -2;
			_current = default;
			return false;
		}

		private void ValidateCurrent()
		{
			if (_index == -1)
			{
				throw new InvalidOperationException("The enumerator has not been started.");
			}
			if (_index == -2)
			{
				throw new InvalidOperationException("The enumerator has reached the end of the collection.");
			}
		}

		private void ValidateVersion()
		{
			if (_version != _dictionary._version)
			{
				throw new InvalidOperationException("The enumerator is not valid because the dictionary changed.");
			}
		}

		void IEnumerator.Reset()
		{
			ValidateVersion();
			_index = -1;
			_current = default;
		}
	}

	protected KeyedDictionaryEntryCollection<TKey> _keyedEntryCollection;

	private int _countCache;

	private Dictionary<TKey, TValue> _dictionaryCache = new Dictionary<TKey, TValue>();

	private int _dictionaryCacheVersion;

	private int _version;

	[NonSerialized]
	private SerializationInfo _siInfo;

	public IEqualityComparer<TKey> Comparer => _keyedEntryCollection.Comparer;

	public int Count => _keyedEntryCollection.Count;

	public Dictionary<TKey, TValue>.KeyCollection Keys => TrueDictionary.Keys;

	public TValue this[TKey key]
	{
		get
		{
			return (TValue)_keyedEntryCollection[key].Value;
		}
		set
		{
			DoSetEntry(key, value);
		}
	}

	public Dictionary<TKey, TValue>.ValueCollection Values => TrueDictionary.Values;

	private Dictionary<TKey, TValue> TrueDictionary
	{
		get
		{
			if (_dictionaryCacheVersion != _version)
			{
				_dictionaryCache.Clear();
				foreach (DictionaryEntry item in _keyedEntryCollection)
				{
					_dictionaryCache.Add((TKey)item.Key, (TValue)item.Value);
				}
				_dictionaryCacheVersion = _version;
			}
			return _dictionaryCache;
		}
	}

	ICollection<TKey> IDictionary<TKey, TValue>.Keys => Keys;

	ICollection<TValue> IDictionary<TKey, TValue>.Values => Values;

	TValue IDictionary<TKey, TValue>.this[TKey key]
	{
		get
		{
			return (TValue)_keyedEntryCollection[key].Value;
		}
		set
		{
			DoSetEntry(key, value);
		}
	}

	bool IDictionary.IsFixedSize => false;

	bool IDictionary.IsReadOnly => false;

	object IDictionary.this[object key]
	{
		get
		{
			return _keyedEntryCollection[(TKey)key].Value;
		}
		set
		{
			DoSetEntry((TKey)key, (TValue)value);
		}
	}

	ICollection IDictionary.Keys => Keys;

	ICollection IDictionary.Values => Values;

	int ICollection<KeyValuePair<TKey, TValue>>.Count => _keyedEntryCollection.Count;

	bool ICollection<KeyValuePair<TKey, TValue>>.IsReadOnly => false;

	int ICollection.Count => _keyedEntryCollection.Count;

	bool ICollection.IsSynchronized => ((ICollection)_keyedEntryCollection).IsSynchronized;

	object ICollection.SyncRoot => ((ICollection)_keyedEntryCollection).SyncRoot;

	event NotifyCollectionChangedEventHandler INotifyCollectionChanged.CollectionChanged
	{
		add
		{
			CollectionChanged += value;
		}
		remove
		{
			CollectionChanged -= value;
		}
	}

	protected virtual event NotifyCollectionChangedEventHandler CollectionChanged;

	event PropertyChangedEventHandler INotifyPropertyChanged.PropertyChanged
	{
		add
		{
			PropertyChanged += value;
		}
		remove
		{
			PropertyChanged -= value;
		}
	}

	protected virtual event PropertyChangedEventHandler PropertyChanged;

	public ObservableDictionary()
	{
		_keyedEntryCollection = new KeyedDictionaryEntryCollection<TKey>();
	}

	public ObservableDictionary(IDictionary<TKey, TValue> dictionary)
	{
		_keyedEntryCollection = new KeyedDictionaryEntryCollection<TKey>();
		foreach (KeyValuePair<TKey, TValue> item in dictionary)
		{
			DoAddEntry(item.Key, item.Value);
		}
	}

	public ObservableDictionary(IEqualityComparer<TKey> comparer)
	{
		_keyedEntryCollection = new KeyedDictionaryEntryCollection<TKey>(comparer);
	}

	public ObservableDictionary(IDictionary<TKey, TValue> dictionary, IEqualityComparer<TKey> comparer)
	{
		_keyedEntryCollection = new KeyedDictionaryEntryCollection<TKey>(comparer);
		foreach (KeyValuePair<TKey, TValue> item in dictionary)
		{
			DoAddEntry(item.Key, item.Value);
		}
	}

	protected ObservableDictionary(SerializationInfo info, StreamingContext context)
	{
		_siInfo = info;
	}

	public void Add(TKey key, TValue value)
	{
		DoAddEntry(key, value);
	}

	public void Clear()
	{
		DoClearEntries();
	}

	public bool ContainsKey(TKey key)
	{
		return _keyedEntryCollection.Contains(key);
	}

	public bool ContainsValue(TValue value)
	{
		return TrueDictionary.ContainsValue(value);
	}

	public IEnumerator GetEnumerator()
	{
		return new Enumerator<TKey, TValue>(this, isDictionaryEntryEnumerator: false);
	}

	public bool Remove(TKey key)
	{
		return DoRemoveEntry(key);
	}

	public bool TryGetValue(TKey key, out TValue value)
	{
		bool flag = _keyedEntryCollection.Contains(key);
		value = (flag ? ((TValue)_keyedEntryCollection[key].Value) : default(TValue));
		return flag;
	}

	protected virtual bool AddEntry(TKey key, TValue value)
	{
		_keyedEntryCollection.Add(new DictionaryEntry(key, value));
		return true;
	}

	protected virtual bool ClearEntries()
	{
		bool flag = Count > 0;
		if (flag)
		{
			_keyedEntryCollection.Clear();
		}
		return flag;
	}

	protected int GetIndexAndEntryForKey(TKey key, out DictionaryEntry entry)
	{
		entry = default;
		int result = -1;
		if (_keyedEntryCollection.Contains(key))
		{
			entry = _keyedEntryCollection[key];
			result = _keyedEntryCollection.IndexOf(entry);
		}
		return result;
	}

	protected virtual void OnCollectionChanged(NotifyCollectionChangedEventArgs args)
	{
		if (CollectionChanged != null)
		{
			CollectionChanged(this, args);
		}
	}

	protected virtual void OnPropertyChanged(string name)
	{
		if (PropertyChanged != null)
		{
			PropertyChanged(this, new PropertyChangedEventArgs(name));
		}
	}

	protected virtual bool RemoveEntry(TKey key)
	{
		return _keyedEntryCollection.Remove(key);
	}

	protected virtual bool SetEntry(TKey key, TValue value)
	{
		bool flag = _keyedEntryCollection.Contains(key);
		if (flag && value.Equals((TValue)_keyedEntryCollection[key].Value))
		{
			return false;
		}
		if (flag)
		{
			_keyedEntryCollection.Remove(key);
		}
		_keyedEntryCollection.Add(new DictionaryEntry(key, value));
		return true;
	}

	private void DoAddEntry(TKey key, TValue value)
	{
		if (AddEntry(key, value))
		{
			_version++;
			int indexAndEntryForKey = GetIndexAndEntryForKey(key, out var entry);
			FireEntryAddedNotifications(entry, indexAndEntryForKey);
		}
	}

	private void DoClearEntries()
	{
		if (ClearEntries())
		{
			_version++;
			FireResetNotifications();
		}
	}

	private bool DoRemoveEntry(TKey key)
	{
		int indexAndEntryForKey = GetIndexAndEntryForKey(key, out var entry);
		bool flag = RemoveEntry(key);
		if (flag)
		{
			_version++;
			if (indexAndEntryForKey > -1)
			{
				FireEntryRemovedNotifications(entry, indexAndEntryForKey);
			}
		}
		return flag;
	}

	private void DoSetEntry(TKey key, TValue value)
	{
		int indexAndEntryForKey = GetIndexAndEntryForKey(key, out var entry);
		if (SetEntry(key, value))
		{
			_version++;
			if (indexAndEntryForKey > -1)
			{
				FireEntryRemovedNotifications(entry, indexAndEntryForKey);
				_countCache--;
			}
			indexAndEntryForKey = GetIndexAndEntryForKey(key, out entry);
			FireEntryAddedNotifications(entry, indexAndEntryForKey);
		}
	}

	private void FireEntryAddedNotifications(DictionaryEntry entry, int index)
	{
		FirePropertyChangedNotifications();
		if (index > -1)
		{
			OnCollectionChanged(new NotifyCollectionChangedEventArgs(NotifyCollectionChangedAction.Add, new KeyValuePair<TKey, TValue>((TKey)entry.Key, (TValue)entry.Value), index));
		}
		else
		{
			OnCollectionChanged(new NotifyCollectionChangedEventArgs(NotifyCollectionChangedAction.Reset));
		}
	}

	private void FireEntryRemovedNotifications(DictionaryEntry entry, int index)
	{
		FirePropertyChangedNotifications();
		if (index > -1)
		{
			OnCollectionChanged(new NotifyCollectionChangedEventArgs(NotifyCollectionChangedAction.Remove, new KeyValuePair<TKey, TValue>((TKey)entry.Key, (TValue)entry.Value), index));
		}
		else
		{
			OnCollectionChanged(new NotifyCollectionChangedEventArgs(NotifyCollectionChangedAction.Reset));
		}
	}

	private void FirePropertyChangedNotifications()
	{
		if (Count != _countCache)
		{
			_countCache = Count;
			OnPropertyChanged("Count");
			OnPropertyChanged("Item[]");
			OnPropertyChanged("Keys");
			OnPropertyChanged("Values");
		}
	}

	private void FireResetNotifications()
	{
		FirePropertyChangedNotifications();
		OnCollectionChanged(new NotifyCollectionChangedEventArgs(NotifyCollectionChangedAction.Reset));
	}

	void IDictionary<TKey, TValue>.Add(TKey key, TValue value)
	{
		DoAddEntry(key, value);
	}

	bool IDictionary<TKey, TValue>.Remove(TKey key)
	{
		return DoRemoveEntry(key);
	}

	bool IDictionary<TKey, TValue>.ContainsKey(TKey key)
	{
		return _keyedEntryCollection.Contains(key);
	}

	bool IDictionary<TKey, TValue>.TryGetValue(TKey key, out TValue value)
	{
		return TryGetValue(key, out value);
	}

	void IDictionary.Add(object key, object value)
	{
		DoAddEntry((TKey)key, (TValue)value);
	}

	void IDictionary.Clear()
	{
		DoClearEntries();
	}

	bool IDictionary.Contains(object key)
	{
		return _keyedEntryCollection.Contains((TKey)key);
	}

	IDictionaryEnumerator IDictionary.GetEnumerator()
	{
		return new Enumerator<TKey, TValue>(this, isDictionaryEntryEnumerator: true);
	}

	void IDictionary.Remove(object key)
	{
		DoRemoveEntry((TKey)key);
	}

	void ICollection<KeyValuePair<TKey, TValue>>.Add(KeyValuePair<TKey, TValue> kvp)
	{
		DoAddEntry(kvp.Key, kvp.Value);
	}

	void ICollection<KeyValuePair<TKey, TValue>>.Clear()
	{
		DoClearEntries();
	}

	bool ICollection<KeyValuePair<TKey, TValue>>.Contains(KeyValuePair<TKey, TValue> kvp)
	{
		return _keyedEntryCollection.Contains(kvp.Key);
	}

	void ICollection<KeyValuePair<TKey, TValue>>.CopyTo(KeyValuePair<TKey, TValue>[] array, int index)
	{
		if (array == null)
		{
			throw new ArgumentNullException("CopyTo() failed:  array parameter was null");
		}
		if (index < 0 || index > array.Length)
		{
			throw new ArgumentOutOfRangeException("CopyTo() failed:  index parameter was outside the bounds of the supplied array");
		}
		if (array.Length - index < _keyedEntryCollection.Count)
		{
			throw new ArgumentException("CopyTo() failed:  supplied array was too small");
		}
		foreach (DictionaryEntry item in _keyedEntryCollection)
		{
			ref KeyValuePair<TKey, TValue> reference = ref array[index++];
			reference = new KeyValuePair<TKey, TValue>((TKey)item.Key, (TValue)item.Value);
		}
	}

	bool ICollection<KeyValuePair<TKey, TValue>>.Remove(KeyValuePair<TKey, TValue> kvp)
	{
		return DoRemoveEntry(kvp.Key);
	}

	void ICollection.CopyTo(Array array, int index)
	{
		((ICollection)_keyedEntryCollection).CopyTo(array, index);
	}

	IEnumerator<KeyValuePair<TKey, TValue>> IEnumerable<KeyValuePair<TKey, TValue>>.GetEnumerator()
	{
		return new Enumerator<TKey, TValue>(this, isDictionaryEntryEnumerator: false);
	}

	IEnumerator IEnumerable.GetEnumerator()
	{
		return GetEnumerator();
	}

	public virtual void GetObjectData(SerializationInfo info, StreamingContext context)
	{
		if (info == null)
		{
			throw new ArgumentNullException("info");
		}
		Collection<DictionaryEntry> collection = new Collection<DictionaryEntry>();
		foreach (DictionaryEntry item in _keyedEntryCollection)
		{
			collection.Add(item);
		}
		info.AddValue("entries", collection);
	}

	public virtual void OnDeserialization(object sender)
	{
		if (_siInfo == null)
		{
			return;
		}
		Collection<DictionaryEntry> collection = (Collection<DictionaryEntry>)_siInfo.GetValue("entries", typeof(Collection<DictionaryEntry>));
		foreach (DictionaryEntry item in collection)
		{
			AddEntry((TKey)item.Key, (TValue)item.Value);
		}
	}
}
